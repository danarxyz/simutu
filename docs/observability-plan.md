# SIMUTU — Rencana Observability Lengkap

**Status:** Draft v1
**Tanggal:** 2026-05-24
**Scope:** Semua layer — Nginx → Laravel → Queue → Gotenberg → PostgreSQL → Redis → Fonnte
**Tujuan:** Menjawab pertanyaan operasional, security, compliance, dan performa dengan bukti, bukan tebakan.

---

## 0. Prinsip

1. **Capture luas, retention/alert ketat.** Storage murah, konteks tidak ternilai.
2. **Pisahkan stream berdasarkan audience & retention**, bukan level.
3. **Structured JSON di semua channel** kecuali audit (di DB).
4. **`request_id` benang merah** dari edge sampai background job.
5. **PII redaction wajib** — data pasien tidak boleh leak ke stdout/log file.
6. **Pull-based observability untuk metrics** (Pulse), push-based untuk events (log).
7. **Setiap log entry harus bisa dijawab pertanyaan:** *what, who, when, where, why, how long*.

---

## 1. Pertanyaan yang Harus Bisa Dijawab

Ini benchmark sukses. Kalau semua bisa dijawab → enterprise level.

### Operasional
- Export PDF user X gagal jam berapa, kenapa, stuck di stage mana (queue/render/upload)?
- Kalkulasi indikator unit IGD bulan April butuh berapa lama? Lebih lambat dari Maret?
- Job mana yang paling sering retry/fail?
- Redis/PostgreSQL connection saturated kapan?
- Memory peak Horizon worker berapa?

### Security / Compliance
- Siapa ubah `target_value` indikator INM-01 dari berapa ke berapa, kapan?
- Ada user yang akses unit di luar haknya (403)?
- Login gagal berulang dari IP mana?
- Admin overwrite data setelah grace period — siapa, kapan, alasan apa (input dari form)?
- File export di-download siapa, kapan, dari IP mana?

### Business
- Unit mana paling sering submit terlambat (>H+5)?
- Indikator mana paling sering denominator=0?
- PDSA mana belum ditindaklanjuti >30 hari?
- WA notif delivery rate per template?

### Forensik / Post-mortem
- Request `req_abc123` lewati layer apa saja, total durasi berapa?
- 5 menit sebelum incident, apa yang terjadi di sistem?

---

## 2. Arsitektur Stream

```
┌────────────────────────────────────────────────────────────────────┐
│                          SIMUTU OBSERVABILITY                       │
├──────────────┬──────────────┬───────────┬──────────┬───────────────┤
│   AUDIT      │   APP        │ SECURITY  │   WA     │  METRICS      │
│   TRAIL      │   LOG        │   LOG     │   LOG    │  (Pulse)      │
├──────────────┼──────────────┼───────────┼──────────┼───────────────┤
│ Storage      │ Storage      │ Storage   │ Storage  │ Storage       │
│ DB           │ stderr→Loki  │ DB        │ DB       │ Redis+DB      │
│ (queryable)  │ /CloudWatch  │ (queryable│(activity-│ (Pulse own)   │
│              │              │  +long-   │ log ch)  │               │
│              │              │  term)    │          │               │
├──────────────┼──────────────┼───────────┼──────────┼───────────────┤
│ Retention    │ Retention    │ Retention │Retention │ Retention     │
│ 365 hari     │ 14 hari      │ 365+ hari │ 90 hari  │ 7 hari hi-res │
│              │              │ (compli-  │          │ 90 hari agg   │
│              │              │  ance)    │          │               │
├──────────────┼──────────────┼───────────┼──────────┼───────────────┤
│ Tool         │ Tool         │ Tool      │ Tool     │ Tool          │
│ spatie/      │ Monolog JSON │ spatie/   │ spatie/  │ Laravel       │
│ activitylog  │ formatter    │ activity- │ activity-│ Pulse         │
│              │              │ log       │ log      │               │
├──────────────┼──────────────┼───────────┼──────────┼───────────────┤
│ Viewer       │ Viewer       │ Viewer    │ Viewer   │ Viewer        │
│ AuditLog     │ Loki/grep    │ AuditLog  │ WaNotif- │ /pulse        │
│ Resource     │              │ Resource  │ ication- │               │
│              │              │ (filter   │ LogRes   │               │
│              │              │ ch=sec)   │          │               │
└──────────────┴──────────────┴───────────┴──────────┴───────────────┘
```

**Cross-cutting:** `request_id`, `user_id`, `unit_id`, `trace_id` di **semua** stream.

---

## 3. Event Taxonomy (Kontrak Sesungguhnya)

Format event name: `<domain>.<action>` — past tense untuk completed, present untuk attempt.

### Audit (DB via activitylog, channel=`model`)
Auto via `LogsActivity` trait. Tidak perlu manual emit. Subject = model.
- `created`, `updated`, `deleted`, `restored` per Eloquent model.
- Wajib `tapActivity()` set `subject_label` (sudah jadi aturan CLAUDE.md).

### App (stderr JSON)
| Event | Trigger | Context wajib |
|-------|---------|---------------|
| `http.request.completed` | Middleware after | method, path, status, duration_ms, route_name |
| `kalkulasi.unit.completed` | LaporanService::buildUnitData() | unit_id, period, indicator_count, duration_ms, cache_hit |
| `kalkulasi.rs.completed` | LaporanService::buildRsData() | scope, period, duration_ms, cache_hit |
| `export.queued` | Job dispatched | export_id, type, user_id |
| `export.started` | Job::handle entry | export_id |
| `export.stage.completed` | Per stage (data/render/upload) | export_id, stage, duration_ms |
| `export.completed` | Job sukses | export_id, total_duration_ms, file_size_bytes |
| `export.failed` | Job::failed | export_id, stage, exception_class, message |
| `cache.invalidated` | Observer fired | model, key_pattern |
| `grace_period.lock.applied` | Scheduled cmd | locked_count, period |
| `pdsa.submitted` | Create | pdsa_id, indicator_id, unit_id |

### Security (DB via activitylog, channel=`security`)
| Event | Trigger |
|-------|---------|
| `auth.login.succeeded` | Authenticated event |
| `auth.login.failed` | Failed event |
| `auth.login.locked` | Throttle hit |
| `auth.logout` | Logout event |
| `auth.password.changed` | User update |
| `authz.denied` | Gate::after / Policy returns false |
| `authz.scope.bypassed` | Admin akses unit di luar haknya (legitimate) |
| `export.downloaded` | Download endpoint hit |
| `signature.applied` | TTD signed |
| `grace_period.override` | Admin unlock manual |

### WA (DB via activitylog, channel=`wa`)
| Event | Trigger |
|-------|---------|
| `wa.dispatched` | Job queued |
| `wa.sent` | Fonnte 200 |
| `wa.failed` | Fonnte non-2xx atau exception |
| `wa.retry` | Backoff fired |

### Metrics (Pulse — auto)
- HTTP request rate/latency/error rate
- Queue throughput per queue
- Slow queries
- Cache hit ratio
- Exception count
- Custom Pulse recorders: export duration, kalkulasi duration

---

## 4. Konteks Wajib (Log Processor)

Semua entry **wajib** punya:

```php
[
    'timestamp'   => ISO8601 with tz,
    'level'       => 'debug|info|warning|error|critical',
    'stream'      => 'app|security|wa',
    'event'       => '<domain>.<action>',
    'request_id'  => 'req_<ulid>',     // dari middleware
    'trace_id'    => same as request_id atau parent
    'user_id'     => int|null,
    'unit_id'     => int|null,         // dari scoped context
    'role'        => string|null,
    'ip'          => string|null,
    'user_agent'  => string|null,
    'duration_ms' => int|null,
    'context'     => [...],            // event-specific payload (sudah di-redact)
]
```

**Implementasi:** Custom `Monolog\Processor` injected via `tap()` di `config/logging.php`.

---

## 5. PII Redaction

### Daftar field sensitive (auto-redact)
- `password`, `password_confirmation`, `current_password`
- `remember_token`, `api_token`, `session_token`
- `nik`, `nomor_rm`, `nomor_bpjs`
- `phone`, `whatsapp_number` (mask: `0813****1234`)
- `email` (mask: `da***@gmail.com`)
- Email body / WA body → hash, jangan plain

### Implementasi
```php
// app/Logging/PiiRedactor.php
class PiiRedactor
{
    private const SENSITIVE_KEYS = ['password', 'nik', 'nomor_rm', ...];
    private const MASKED = ['phone', 'email', 'whatsapp_number'];

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $this->scrub($record->context);
        return $record->with(context: $context);
    }
}
```

Daftar di `config/logging.php` per channel via `tap`.

---

## 6. Request ID Carrier

### HTTP Layer
```php
// app/Http/Middleware/AssignRequestId.php
public function handle(Request $request, Closure $next)
{
    $id = $request->header('X-Request-Id') ?? 'req_' . Str::ulid();
    $request->attributes->set('request_id', $id);
    Context::add('request_id', $id);          // Laravel 11+ Context facade
    Context::add('user_id', Auth::id());
    Context::add('ip', $request->ip());

    $response = $next($request);
    $response->headers->set('X-Request-Id', $id);
    return $response;
}
```

### Queue Layer
```php
// app/Providers/AppServiceProvider.php
Queue::createPayloadUsing(fn () => [
    'request_id' => Context::get('request_id'),
    'user_id'    => Context::get('user_id'),
]);

Queue::before(function (JobProcessing $event) {
    $payload = $event->job->payload();
    Context::add('request_id', $payload['request_id'] ?? 'job_' . Str::ulid());
    Context::add('user_id', $payload['user_id'] ?? null);
});
```

### Nginx (opsional)
```nginx
proxy_set_header X-Request-Id $request_id;   # nginx generates if not present
add_header X-Request-Id $request_id always;
```

---

## 7. Konfigurasi Channel

```php
// config/logging.php

'channels' => [
    'stack' => [
        'driver' => 'stack',
        'channels' => ['app'],
    ],

    'app' => [
        'driver' => 'monolog',
        'handler' => StreamHandler::class,
        'with' => ['stream' => 'php://stderr'],
        'formatter' => JsonFormatter::class,
        'tap' => [
            App\Logging\Tap\InjectContext::class,
            App\Logging\Tap\PiiRedactor::class,
        ],
        'level' => env('LOG_LEVEL', 'info'),
    ],

    // Security & WA via activitylog (DB), config-nya di config/activitylog.php
    // Pakai log_name = 'security' / 'wa' saat manual emit
],
```

```php
// Manual emit security event
activity('security')
    ->causedBy($user)
    ->withProperties([
        'event'      => 'authz.denied',
        'route'      => $request->path(),
        'ip'         => $request->ip(),
        'request_id' => Context::get('request_id'),
    ])
    ->log('Akses ditolak ke ' . $request->path());
```

---

## 8. Performance Layer (Pulse)

### Install
```bash
composer require laravel/pulse
php artisan pulse:install
php artisan migrate
```

### Recorder kustom SIMUTU
```php
// app/Pulse/Recorders/SlowKalkulasi.php
class SlowKalkulasi
{
    public function record(KalkulasiCompleted $event): ?Entry
    {
        if ($event->durationMs < 1000) return null;
        return new Entry($event->time, 'slow_kalkulasi', [
            'unit_id'  => $event->unitId,
            'period'   => $event->period,
            'duration' => $event->durationMs,
        ]);
    }
}
```

### Card dashboard
- Request rate & p95
- Slow queries (>500ms)
- Slow kalkulasi (>1s)
- Slow export (>30s)
- Failed jobs
- Cache hit ratio
- Queue depth per queue

### Authorization
`Gate::define('viewPulse', fn ($u) => $u->hasRole('admin'))` di `AuthServiceProvider`.

---

## 9. Layer-by-Layer Coverage

### 9.1 Nginx
- Access log JSON format dengan `$request_id`
- Error log level `warn`
- Log shipping: stdout (Docker) → Loki/CloudWatch
```nginx
log_format json escape=json '{"time":"$time_iso8601","request_id":"$request_id",'
    '"method":"$request_method","path":"$uri","status":$status,'
    '"duration_ms":$request_time*1000,"ip":"$remote_addr","ua":"$http_user_agent"}';
```

### 9.2 PHP-FPM / Laravel HTTP
- Middleware `AssignRequestId` (group `web` + `api`)
- `LogHttpRequest` middleware emit `http.request.completed`
- Exception handler: structured log di `report()` dengan context wajib
- Slow request alert: >2s warn, >5s error

### 9.3 Queue / Horizon
- `Queue::before/after` hook → emit `job.started`, `job.completed`
- `Queue::failing` → emit `job.failed` dengan exception, attempt count
- Horizon dashboard auth via `Gate::define('viewHorizon')`
- Horizon metrics snapshot scheduled `horizon:snapshot` tiap 5 menit
- Long wait notification via Horizon `waits` config

### 9.4 Database (PostgreSQL)
- Slow query log `log_min_duration_statement = 500` di postgres conf
- `pg_stat_statements` extension aktif
- Pulse slow query recorder
- Connection pool monitoring (pg_stat_activity)

### 9.5 Redis
- `redis-cli INFO` scraped ke Pulse
- Connection saturation alert via Pulse server card
- Slow log: `redis-cli SLOWLOG GET 10`

### 9.6 Gotenberg
- Health check endpoint poll setiap 1 menit
- Response time tracked di app log via `export.stage.completed` stage=`render`
- Container log → stdout → Docker

### 9.7 Fonnte (WA)
- Setiap call dicatat di `wa_notification_log` table
- Status: `dispatched|sent|failed|retry`
- Response payload disimpan (truncated 1KB)
- Daily aggregate: success rate per template/unit

### 9.8 File Storage (Local — R2 dibatalkan, lihat ADR-006)
- Write duration tracked sebagai `export.stage.completed` stage=`save`
- Download dicatat security event `export.downloaded` (audit-relevant)
- Akses download via endpoint auth-gated (`/exports/{id}/download`) — log generation di sisi Laravel, bukan signed URL cloud

### 9.9 Scheduler
- Laravel scheduler `withoutOverlapping()` + `onSuccess`/`onFailure` hook → log
- Setiap command emit `scheduler.command.completed` dengan duration

---

## 10. Alerting

| Trigger | Channel | Threshold |
|---------|---------|-----------|
| Error rate spike | WA admin | >10/min selama 5 menit |
| Job failed | WA admin | >3 dalam 10 menit per job class |
| Slow request | Log only | >5s |
| Export stuck | Already handled by `CleanupExpiredExportsJob` | >30 menit processing |
| WA delivery rate drop | WA admin | <80% dalam 1 jam |
| DB connection exhausted | WA admin | >90% pool |
| Disk usage | WA admin | >85% |
| Failed login storm | WA admin | >20 dari 1 IP dalam 1 menit |
| Horizon down | WA admin | Heartbeat miss >2 menit |

**Tools:**
- Sentry untuk exception aggregation + dedup (free tier cukup utk SIMUTU)
- Custom WA alert job pakai `WaNotificationService` (sudah ada)
- Uptime Kuma utk uptime monitoring eksternal

---

## 11. Compliance Mapping (RS / Akreditasi)

| Kebutuhan Akreditasi | Stream | Retention |
|---------------------|--------|-----------|
| Siapa input/ubah data indikator | Audit Trail | 365 hari minimum |
| Siapa akses laporan | Security | 365 hari |
| Siapa download dokumen | Security | 365 hari |
| TTD elektronik trail | Audit Trail | Permanent |
| Login attempt log | Security | 90 hari |
| Data modification history | Audit Trail | 365 hari |

**Catatan:** Cek regulasi spesifik Kemenkes / KARS — retention bisa harus lebih lama (5 tahun untuk rekam medis). Konfirmasi dgn Ka. Mutu sebelum finalize.

---

## 12. Roadmap Eksekusi

### Phase 1 — Fondasi (3-5 hari)
**Goal:** Infrastructure plumbing siap sebelum content.

1. Install Laravel Context facade usage (Laravel 11+)
2. `AssignRequestId` middleware (web + api group)
3. Queue payload `request_id` carrier (`Queue::createPayloadUsing` + `Queue::before`)
4. `InjectContext` log processor (inject request_id, user_id, unit_id, ip, ua)
5. `PiiRedactor` log processor + daftar field sensitive
6. `config/logging.php` channel restructure (app=stderr JSON)
7. `config/activitylog.php` multi-channel setup (`model`, `security`, `wa`)
8. Nginx access log JSON + `X-Request-Id` propagation

**Verify:** Spawn request, lihat `request_id` muncul di nginx → laravel → queue job log. PII tidak leak.

### Phase 2 — Audit Trail Fix + Table Hygiene (3-4 hari)
**Goal:** Konteks Sesi audit kosong → terisi lengkap. Table performa terjaga tanpa partitioning.

**Keputusan arsitektur:** Tabel `activity_log` tetap flat (tidak dipartisi). Volume RS Prima Medika (~500 event/hari) tidak justify overhead pg_partman. Solusi: proper indexing + mandatory UI filter + cleanup lebih sering.

1. Fix `tapActivity()` di semua model penting: User, Indicator, DailyInput, PdsaRecord, AtlRecord, ExportRecord, RevisionRequest, SignatureRole
2. Inject `ip`, `user_agent`, `role`, `request_id` ke `causedBy()` properties via observer
3. `AuditLogResource` filter by channel (`model|security|wa`)
4. `AuditLogResource` detail page tampil readable diff (old → new)
5. **Pindah `activitylog:clean` dari `monthly` → `weekly`** — tabel lebih lean, DELETE batch lebih kecil = tidak ada table lock
6. **Buat migration tambah indexes `activity_log`:**
   - B-tree pada `(causer_id)`, `(subject_type, subject_id)`, `(log_name)`
   - BRIN pada `(created_at)` — append-only table, BRIN cost sangat rendah, 128x lebih kecil dari B-tree
7. **`AuditLogResource`: wajibkan filter `created_at`** dengan default "30 hari terakhir" — mencegah open-ended query full table scan. Filter tidak bisa dihapus user.

**Verify:** Update indikator, audit row punya semua context. Filter by user/unit/period works. `EXPLAIN ANALYZE` query `causer_id` + `log_name` pakai index (bukan seq scan).

### Phase 3 — App Log Events (3-4 hari)
**Goal:** Service layer kritis emit structured events.

1. `LaporanService` emit `kalkulasi.unit.completed` + `kalkulasi.rs.completed` dengan timing
2. `ExportLaporanPdfJob` emit per-stage event (data/render/upload)
3. HTTP middleware `LogHttpRequest` emit `http.request.completed`
4. `DailyInputObserver` emit `cache.invalidated`
5. Exception handler structured emit
6. Scheduler hook emit per command

**Verify:** Tail stderr saat operasi, semua event terstruktur. Bisa `jq` filter by event/user_id.

### Phase 4 — Security Channel (2 hari)
**Goal:** Policy violations + sensitive ops dicatat queryable.

1. `Gate::after` global hook → emit `authz.denied` jika false
2. Login event listener (sudah ada di Spatie) → channel `security`
3. Download endpoint (`/exports/{id}/download`) emit `export.downloaded`
4. Signature flow emit `signature.applied`
5. Admin grace period override emit `grace_period.override` dengan reason

**Verify:** Coba akses cross-unit, security row muncul. Filter by event=`authz.denied` works.

### Phase 5 — WA Stream (1-2 hari)
**Goal:** WA delivery observable.

1. `SendWaMessageJob` log dispatched/sent/failed/retry ke channel `wa`
2. `WaNotificationLogResource` filter & aggregate (success rate per template)
3. Daily aggregate report (success rate <80% trigger admin alert)

**Verify:** Send test WA, full lifecycle tercatat. Aggregate page tampil benar.

### Phase 6 — Pulse + Metrics (2-3 hari)
**Goal:** Real-time perf visibility.

1. Install Pulse, migrate, auth gate
2. Custom recorder: `SlowKalkulasi`, `SlowExport`
3. `pulse:check` scheduled task
4. Dashboard /pulse aksesibel admin
5. Pulse retention config (7d hi-res, 90d agg)

**Verify:** Pulse dashboard tampil real traffic. Slow ops surface di card.

### Phase 7 — Alerting (1-2 hari)
**Goal:** Critical events push notify, bukan polling manual.

1. Sentry install + DSN
2. WA alert job: error rate, failed job spike, login storm
3. Uptime Kuma external monitoring
4. Alert dedup + threshold (jangan spam)

**Verify:** Trigger fake error storm di staging, alert sampai dalam <2 menit.

### Phase 8 — Documentation & Contract (1 hari)
**Goal:** Niko + future dev otomatis ikut convention.

1. `docs/engineering/OBSERVABILITY_CONTRACT.md` — event taxonomy + cara emit
2. CLAUDE.md update — section "Observability Rules"
3. ADR-022 (atau update ADR-021) finalize
4. PR template checklist: "Apakah fitur ini emit event? Apakah PII safe?"

---

## 13. Anti-Patterns (Jangan Lakukan)

- ❌ `Log::info("user $id did $action")` — string interpolation, susah parse. Pakai context array.
- ❌ Log password / token / NIK plain. Wajib redact.
- ❌ Bikin perf log "stream" terpisah — pakai Pulse.
- ❌ Telescope di production — dev/staging only.
- ❌ Alert per occurrence — wajib dedup + threshold.
- ❌ `dd()` di production code path.
- ❌ Log level `debug` di production .env (kecuali troubleshoot terbatas waktu).
- ❌ Tanpa `request_id` — single source of correlation hilang.
- ❌ Audit pakai `Log::` instead of `activity()` — tidak queryable.

---

## 14. Definition of Done

Observability dianggap selesai kalau:

1. ✅ Semua 3 pertanyaan kategori (§1) bisa dijawab dalam <2 menit pakai tool yang ada.
2. ✅ Satu request bisa di-trace end-to-end via `request_id`.
3. ✅ Audit trail tidak ada row dengan "Konteks Sesi: -".
4. ✅ PII audit pass — grep `password|nik|nomor_rm` di log file = 0 hit.
5. ✅ Pulse dashboard live, p95 latency visible.
6. ✅ Alert pernah trigger di staging, masuk WA admin dalam <2 menit.
7. ✅ Niko bikin fitur baru, otomatis tahu wajib emit event apa (dari contract doc).

---

## 15. Out of Scope (Future)

- Distributed tracing (OpenTelemetry) — SIMUTU monolith, belum perlu.
- Log shipping ke external SaaS (Datadog/New Relic) — cost vs benefit belum justify.
- ML-based anomaly detection — over-engineering untuk skala SIMUTU.
- Custom metrics storage (Prometheus) — Pulse cukup.

Revisit kalau: traffic >100 RPS, multi-server deployment, atau compliance audit baru.
