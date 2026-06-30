# SIMUTU — Observability Contract

Dokumen ini adalah kontrak implementasi. Setiap fitur baru wajib ikut aturan di sini.

---

## 1. Activity Log — Strategi Tabel

### Keputusan
Tabel `activity_log` tetap **flat** (tidak dipartisi per bulan).

**Alasan:** Volume RS Prima Medika (~500 event/hari = ~180k/tahun) tidak justify overhead PostgreSQL native partitioning. Query pattern `AuditLogResource` filter by `causer_id`, `log_name`, `subject_type` — bukan by `created_at` saja — sehingga partition pruning tidak efektif.

### Index Wajib

```sql
-- B-tree untuk query filter umum
CREATE INDEX idx_activity_log_causer    ON activity_log (causer_id);
CREATE INDEX idx_activity_log_subject   ON activity_log (subject_type, subject_id);
CREATE INDEX idx_activity_log_log_name  ON activity_log (log_name);

-- BRIN untuk append-only pattern (128x lebih kecil dari B-tree)
CREATE INDEX idx_activity_log_created_brin ON activity_log USING BRIN (created_at);
```

### Cleanup Schedule

`activitylog:clean` dijadwalkan **weekly** (bukan monthly). Alasan: batch DELETE lebih kecil = tidak ada table lock.

```php
// app/Console/Kernel.php atau routes/console.php
Schedule::command('activitylog:clean')->weekly()->onSuccess(function () {
    Log::info('activitylog.pruned', ['event' => 'scheduler.command.completed']);
});
```

### UI Enforcement

`AuditLogResource` WAJIB punya filter `created_at` dengan default **30 hari terakhir**. Filter tidak boleh bisa dikosongkan (mencegah full table scan).

```php
// Pattern di AuditLogResource::table()
Tables\Filters\Filter::make('created_at')
    ->form([
        Forms\Components\DatePicker::make('from')->default(now()->subDays(30)),
        Forms\Components\DatePicker::make('until')->default(now()),
    ])
    ->query(fn ($query, $data) => $query
        ->when($data['from'],  fn ($q) => $q->whereDate('created_at', '>=', $data['from']))
        ->when($data['until'], fn ($q) => $q->whereDate('created_at', '<=', $data['until']))
    )
    ->indicateUsing(fn ($data) => $data['from']
        ? 'Dari: ' . $data['from'] . ' s/d ' . ($data['until'] ?? 'sekarang')
        : null
    ),
```

---

## 2. Stream Taxonomy

| Stream | Storage | Retention | Tool | Channel Name |
|--------|---------|-----------|------|-------------|
| Audit Trail | DB | 365 hari | spatie/activitylog | `model` |
| Security | DB | 365 hari | spatie/activitylog | `security` |
| WA | DB | 90 hari | spatie/activitylog | `wa` |
| App Log | stderr JSON | 14 hari | Monolog JsonFormatter | `app` |
| Metrics | Redis + DB | 7d hi-res, 90d agg | Laravel Pulse | — |

---

## 3. Context Wajib per Log Entry

Setiap log entry (app channel maupun activitylog properties) **wajib** punya:

```php
[
    'event'      => '<domain>.<action>',   // past tense, e.g. 'export.completed'
    'request_id' => 'req_<ulid>',          // dari Context::get('request_id')
    'user_id'    => int|null,
    'unit_id'    => int|null,
    'role'       => string|null,
    'ip'         => string|null,
    'duration_ms'=> int|null,              // wajib untuk operasi yang punya timing
]
```

---

## 4. Event Taxonomy

Format: `<domain>.<action>` — past tense untuk completed, present untuk attempt.

### App Channel (stderr JSON)

| Event | Trigger |
|-------|---------|
| `http.request.completed` | Middleware after |
| `kalkulasi.unit.completed` | `LaporanService::buildUnitData()` |
| `kalkulasi.rs.completed` | `LaporanService::buildRsData()` |
| `export.queued` | Job dispatched |
| `export.started` | Job::handle entry |
| `export.stage.completed` | Per stage (data/render/upload) |
| `export.completed` | Job sukses |
| `export.failed` | Job::failed |
| `cache.invalidated` | DailyInputObserver |
| `grace_period.lock.applied` | Scheduled command |
| `scheduler.command.completed` | Setiap scheduled command |

### Security Channel (DB via activitylog, `log_name='security'`)

| Event | Trigger |
|-------|---------|
| `auth.login.succeeded` | Authenticated event |
| `auth.login.failed` | Failed event |
| `auth.login.locked` | Throttle hit |
| `auth.logout` | Logout event |
| `authz.denied` | Gate::after returns false |
| `export.downloaded` | `/exports/{id}/download` |
| `signature.applied` | TTD signed |
| `grace_period.override` | Admin unlock manual |

### WA Channel (DB via activitylog, `log_name='wa'`)

| Event | Trigger |
|-------|---------|
| `wa.dispatched` | Job queued |
| `wa.sent` | Fonnte 200 |
| `wa.failed` | Fonnte non-2xx / exception |
| `wa.retry` | Backoff fired |

---

## 5. PII Redaction — Field Wajib Redact

Field berikut **TIDAK BOLEH** muncul plain di log manapun:

| Field | Perlakuan |
|-------|-----------|
| `password`, `password_confirmation` | Drop — jangan log sama sekali |
| `remember_token`, `api_token` | Drop |
| `nik`, `nomor_rm`, `nomor_bpjs` | Drop |
| `phone`, `whatsapp_number` | Mask: `0813****1234` |
| `email` | Mask: `da***@gmail.com` |
| WA/email body | Hash SHA-256, jangan plain |

Implementasi: `App\Logging\PiiRedactor` (Monolog Processor) injected via `tap` di `config/logging.php`.

---

## 6. Cara Emit — Contoh Baku

### App log (structured)
```php
// BENAR
Log::info('export.completed', [
    'event'        => 'export.completed',
    'export_id'    => $export->id,
    'duration_ms'  => $durationMs,
    'file_size'    => $fileSize,
    'request_id'   => Context::get('request_id'),
]);

// SALAH — string interpolation, tidak bisa jq filter
Log::info("Export $exportId selesai dalam {$durationMs}ms");
```

### Security event
```php
activity('security')
    ->causedBy($user)
    ->withProperties([
        'event'      => 'authz.denied',
        'route'      => $request->path(),
        'ip'         => $request->ip(),
        'request_id' => Context::get('request_id'),
    ])
    ->log('Akses ditolak');
```

### tapActivity() wajib di setiap Model
```php
public function tapActivity(Activity $activity, string $eventName): void
{
    $activity->properties = $activity->properties->merge([
        'subject_label' => $this->name ?? $this->id,
        'request_id'    => Context::get('request_id'),
        'ip'            => request()->ip(),
        'role'          => Auth::user()?->roles->first()?->name,
    ]);
}
```

---

## 7. Anti-Patterns

- `Log::info("user $id did $action")` → **pakai context array**
- Log password / token / NIK plain → **wajib redact**
- `activitylog:clean` monthly → **ganti weekly**
- Open-ended AuditLog query tanpa date filter → **UI wajib enforce default 30 hari**
- `dd()` di production code path → **tidak pernah**
- Log level `debug` di production `.env` → **hanya saat troubleshoot terbatas waktu**
- Audit via `Log::` bukan `activity()` → **tidak queryable di AuditLogResource**

---

## 8. Checklist PR — Wajib Diverifikasi

Setiap PR yang menyentuh model, service, atau job wajib cek:

- [ ] Model baru punya `tapActivity()` dengan `subject_label` + `request_id`
- [ ] Tidak ada field PII di log context
- [ ] Service method kritis emit event dengan `duration_ms`
- [ ] Tidak ada `Log::info("string $interpolation")`
- [ ] Job baru: emit `started` + `completed`/`failed`

---

*Dokumen ini dikelola bersama `docs/observability-plan.md`. Update keduanya jika ada keputusan baru.*
