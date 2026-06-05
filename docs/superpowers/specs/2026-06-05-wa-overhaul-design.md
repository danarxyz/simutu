# WA Notification System Overhaul — Design Spec
**Date:** 2026-06-05  
**Branch:** develop  
**Scope:** B+ approach — full overhaul of WA feature: logic, UX, anti-ban, quota management, test-send, auto-retry

---

## Background & Problem Statement

SIMUTU sudah punya infrastruktur WA notification (Fonnte, templates, rules, jobs, log) tapi belum production-ready karena:

1. **ADR-008 bypass** — `MonitoringPengisian` dan `EditUser` langsung panggil `WaSendLog::create` + `SendWaMessageJob::dispatch` tanpa lewat `WaNotificationService`
2. **`only_incomplete` condition tidak diimplementasi** — ada di form & model, tapi service mengabaikannya
3. **Template "Data Diubah Admin" tidak punya rule** — event tidak pernah trigger
4. **Phone normalization duplikat** di 3 tempat
5. **Tidak ada quota management** — Fonnte limit 1000 pesan/bulan, bisa habis tanpa admin sadar
6. **Log page minimal** — tidak ada retry, tidak ada preview pesan, badge status dalam Inggris
7. **Monitoring modal** tampilkan template raw `{{variables}}` bukan rendered preview
8. **Tidak ada test-send** — admin tidak bisa verifikasi format pesan sebelum blast nyata
9. **Anti-ban tidak lengkap** — tidak ada stagger, per-recipient cooldown, circuit breaker

---

## Architecture Decisions

### Scope Eksplisit Tidak Masuk
- Bulk retry (risiko duplikasi, tunggu fase berikutnya)
- Dashboard widget stats (nilai di bawah perbaikan log page)
- Webhook delivery receipt dari Fonnte (belum ada di plan Fonnte saat ini)

---

## Section 1 — Foundation & Architecture

### 1.1 Centralisasi ke WaNotificationService

**Tambah method baru:**

```php
// Untuk ad-hoc send yang tidak punya template/rule (nonaktifkan user, dll)
WaNotificationService::dispatchDirect(
    string $phone,
    string $message,
    ?int $unitId,
    string $triggerLabel  // untuk audit log, contoh: "user_deactivated"
): WaSendLog
```

**Refactor caller yang bypass:**
- `MonitoringPengisian.php` (Livewire) — `sendWaReminder()` → pindah ke `dispatchDirect()`
- `MonitoringPengisian.php` (Filament Page) — bulk send → tetap via `dispatchForUnit()`, stagger ditambah di sini
- `EditUser.php` — notifikasi nonaktifkan user → `dispatchDirect()`

**Phone normalization** dikumpulkan ke satu private method `normalizePhone()` di service. Hapus duplikat di Livewire dan EditUser.

### 1.2 Implement `only_incomplete` Condition

Di `WaNotificationService::processRecipient()`, sebelum dispatch:

```php
if ($rule->conditions['only_incomplete'] ?? false) {
    $incomplete = app(LaporanService::class)
        ->getIncompleteDaysCount($unit, now()->year, now()->month - 1);
    if ($incomplete === 0) {
        return; // unit sudah lengkap, skip silently
    }
}
```

Tidak perlu log entry untuk yang di-skip — ini expected behavior, bukan error.

### 1.3 Default Rule untuk "Data Diubah Admin"

Tambah migration (bukan seeder) yang insert default rule jika belum ada:

```php
// Hanya insert jika template AdminDataEdited ada tapi rule = 0
$template = WaTemplate::where('event_type', 'admin_data_edited')->first();
if ($template && $template->rules()->count() === 0) {
    WaNotificationRule::create([
        'wa_template_id' => $template->id,
        'recipients'     => ['type' => 'pic'],
        'timing'         => null,
        'conditions'     => null,
        'is_active'      => true,
    ]);
}
```

### 1.4 WA Opt-out per User

**Migration:** kolom `wa_opt_out boolean default false` di tabel `users`.

**Service enforcement:** di `resolveRecipients()` semua resolver skip user dengan `wa_opt_out = true`.

**UI:** toggle di halaman profil user Unit panel — "Terima notifikasi WhatsApp dari sistem". Label jelas, bukan istilah teknis.

**Catatan:** Admin tidak bisa force-send ke user yang opt-out, kecuali via `dispatchDirect()` (ad-hoc, bukan via rule).

---

## Section 2 — Quota Management (Anti-ban Layer 1 & 2)

### 2.1 Monthly Quota Tracker

**Penyimpanan:** Redis key `wa_quota:YYYY-MM` (integer counter, expire akhir bulan + 3 hari buffer).

**Increment:** Setiap `WaSendLog` berstatus `pending` dibuat untuk pengiriman non-test, counter naik 1.

**Reset:** Scheduler `CleanWaQuotaJob` runs `monthlyOn(1, '00:05')` — reset counter (atau biarkan Redis TTL handle via expire).

**Setting di System Settings:**
- `wa_monthly_cap` — default 1000, configurable admin
- `wa_quota_warning_threshold` — default 300 (sisa), configurable

### 2.2 Priority Tier

Saat kuota sisa < `wa_quota_warning_threshold`:

| Tier | Events | Behavior saat kuota < threshold |
|------|--------|----------------------------------|
| 1 — Kritis | `RevisionRequestSubmitted`, `SubmissionLocked` | Selalu kirim |
| 2 — Penting | `GracePeriodReminder`, `SubmissionOpened`, `AdminDataEdited` | Kirim jika sisa > 50 |
| 3 — Manual | Manual reminder dari Monitoring | Muncul konfirmasi kuota sebelum dispatch |

Saat kuota sisa < 50: Tier 2 di-pause, Tier 3 diblokir dengan notif ke admin.

### 2.3 Konfirmasi Kuota saat Bulk Manual Send

Di modal monitoring, sebelum kirim ke N unit, tampilkan:
> *"Ini akan menggunakan 20 dari 247 kuota tersisa bulan ini (total sudah terpakai: 753/1000). Lanjutkan?"*

### 2.4 Quota Warning Banner

Banner sticky di halaman `wa-templates`, `wa-notification-rules`, `wa-notification-log` ketika sisa < threshold:
- Kuning: sisa < 300 — *"Sisa kuota WA bulan ini: 247 pesan. Pertimbangkan untuk menonaktifkan reminder non-kritis."*
- Merah: sisa < 100 — *"Kuota WA kritis! Hanya notifikasi penting yang akan dikirim."*
- Notifikasi in-app ke semua admin saat pertama kali masuk zona merah.

---

## Section 3 — Anti-ban Layer 3-5

### 3.1 Stagger Bulk Dispatch

Di semua tempat yang dispatch dalam loop, tambah delay bertahap:

```php
foreach ($recipients as $index => $recipient) {
    $this->processRecipient($rule, $unit, $recipient, $context, $index);
}

// Di processRecipient, tambah parameter $index:
SendWaMessageJob::dispatch($log->id, $phone, $message)
    ->delay(now()->addSeconds($index * 5)); // 5 detik antar pesan
```

Default stagger: 5 detik. Configurable via `wa_stagger_seconds` di settings.

### 3.2 Per-Recipient Cooldown Global

Di `WaNotificationService::processRecipient()` sebelum create log:

```php
$cooldownKey = "wa_cooldown:{$phone}";
if (Redis::exists($cooldownKey)) {
    Log::info("WA skipped (cooldown): {$phone}");
    return; // silent skip, tidak buat log entry
}
// Set cooldown SETELAH log dibuat (bukan sebelum), agar hanya trigger saat benar-benar dispatch
```

Cooldown di-set di dalam `SendWaMessageJob::handle()` **setelah** Fonnte konfirmasi success (`status = sent`), bukan saat log pending dibuat. Ini agar kegagalan kirim tidak memblokir retry ke nomor yang sama:
```php
// Di SendWaMessageJob::handle(), setelah $log->update(['status' => 'sent'])
Redis::setex($cooldownKey, config('wa.cooldown_seconds', 21600), '1'); // default 6 jam
```

**Configurable:** `wa_cooldown_hours` di System Settings (default 6 jam).

**Pengecualian:** `dispatchDirect()` (ad-hoc) dan tier-1 events tidak kena cooldown.

### 3.3 Circuit Breaker

Redis key `wa_circuit_open` (boolean, TTL 30 menit).

Trigger open: >10 failed dengan error `rate_limit_exceeded` atau `connection_error` dalam window 1 jam (counter: `wa_circuit_failures:YYYY-MM-DD-HH`).

Behavior saat open:
- `dispatchForUnit()` skip semua tier-2 dan tier-3
- Tier-1 tetap berjalan
- Admin dapat notifikasi in-app: *"Koneksi WA sedang bermasalah. Pengiriman otomatis ditunda 30 menit."*

Auto-close setelah TTL 30 menit expire.

---

## Section 4 — Auto-Retry

### 4.1 Recoverable vs Non-recoverable

| Error | Recoverable | Behavior |
|-------|-------------|----------|
| `429 rate_limit_exceeded` | Ya | Retry dengan `Retry-After` + jitter ±10 detik, max 3× |
| `connection_error` | Ya | Retry 2× dengan backoff 30s, 120s |
| `no_phone_number` | Tidak | Status `failed`, tidak retry |
| `no_pic` | Tidak | Status `failed`, tidak retry |
| Fonnte API error (4xx selain 429) | Tidak | Status `failed`, tidak retry |

### 4.2 Retry Sebagai Log Entry Baru

Log asli tetap ada dengan status `failed` (append-only audit trail).

**Migration:** tambah kolom `retried_from_log_id` nullable FK ke `wa_send_logs.id` (self-referential).

Retry dispatch buat `WaSendLog` baru dengan `retried_from_log_id` = id log gagal.

**UI — Tree view retry attempts:** Di log table, row dengan status `failed` yang punya child retry dapat expand indicator (chevron). Expand menampilkan child row(s) indented dengan status masing-masing.

### 4.3 Max Retry Attempts

Dibatasi max 3 retry attempts per original log. Service cek:
```php
$retryCount = WaSendLog::where('retried_from_log_id', $originalLogId)->count();
if ($retryCount >= 3) return; // stop retry chain
```

---

## Section 5 — Log Page Redesign

### 5.1 Summary Cards (3 kartu di atas tabel)

```
┌─────────────────┐  ┌─────────────────┐  ┌─────────────────────────────┐
│ Terkirim Hari   │  │ Gagal Hari Ini  │  │ Kuota Bulan Ini             │
│ Ini: 12         │  │ 3  [Lihat →]    │  │ ████████░░  247 / 1000      │
└─────────────────┘  └─────────────────┘  └─────────────────────────────┘
```

Klik kartu "Gagal" → auto-set filter status=failed.

### 5.2 Status Badge — Bahasa Indonesia Konsisten

| Nilai DB | Badge label | Warna |
|----------|-------------|-------|
| `pending` | Menunggu | warning (kuning) |
| `sent` | Terkirim | success (hijau) |
| `failed` | Gagal | danger (merah) |
| `retrying` | Dicoba Ulang | info (biru) |

Filter dropdown juga menggunakan label Indonesia yang sama.

### 5.3 Kolom Tabel

| Kolom | Keterangan |
|-------|------------|
| Waktu | Seperti sekarang |
| Unit | Seperti sekarang |
| Penerima | Nama + nomor WA |
| Pesan | Truncated 80 char, tombol expand untuk lihat full (modal) |
| Status | Badge Indonesia + expand indicator jika ada retry children |
| Keterangan | Error dalam bahasa manusia (lihat mapping di bawah) |
| Aksi | Retry button (hanya untuk failed recoverable) |

**Error message mapping** (dari kode teknis ke bahasa Indonesia):
- `no_phone_number` → "Nomor WA tidak terdaftar"
- `no_pic` → "Unit tidak memiliki PIC"
- `rate_limit_exceeded` → "Batas kirim API tercapai"
- `connection_error: ...` → "Koneksi ke server WA gagal"

### 5.4 Retry Button per Row

Muncul hanya jika:
- Status = `failed`
- Error bukan `no_phone_number` atau `no_pic` (non-recoverable)
- Belum ada 3 retry attempts

Klik retry → confirm modal singkat: *"Kirim ulang ke [nama] ([nomor])?"* → dispatch `SendWaMessageJob` baru → buat log baru dengan `retried_from_log_id`.

---

## Section 6 — Monitoring Modal + Rules Display Fix

### 6.1 Rendered Preview di Modal Monitoring

Saat admin pilih unit di multi-select, preview di bawah textarea otomatis render dengan data unit **pertama** yang dipilih.

Di bawah preview, tambah teks kecil:
> *"Preview berdasarkan unit pertama: **Instalasi Gawat Darurat**. Variabel akan disesuaikan per unit saat pengiriman."*

Jika unit pertama tidak punya PIC atau data tidak lengkap, tampilkan placeholder `[nama tidak tersedia]` dengan warna warning di preview.

### 6.2 Rules List — Kolom Penerima & Jadwal

**Penerima:**
- `pic` → `PIC Unit`
- `all_unit_users` → `Semua User Unit`
- `role: unit_operator` → `Operator Unit`
- `role: unit_manager` → `Manajer Unit`

**Jadwal:**
- `null` → `Langsung`
- `{offset_days: 0, time: "08:00"}` → `Hari-H (08:00)`
- `{offset_days: -3, time: "08:00"}` → `H-3 sebelum deadline (08:00)`
- `{offset_days: -1, time: "08:00"}` → `H-1 sebelum deadline (08:00)`

### 6.3 Edit Template Link

Ubah dari navigate ke link yang buka tab baru (`target="_blank"`) dengan label *"Edit di tab baru ↗"*.

### 6.4 WA Readiness Indicator di Monitoring Table

Tambah kolom kecil di tabel Monitoring Pengisian: ikon WA hijau jika PIC unit punya `phone_number` terdaftar, merah jika tidak. Tooltip: "PIC unit ini tidak memiliki nomor WA — notifikasi tidak dapat dikirim." atau "PIC: [nama] — [nomor]".

---

## Section 7 — Test-Send Feature

### 7.1 UI

Tombol **"Kirim Uji"** di header action halaman edit template (setelah "Simpan").

Flow:
1. Klik → slide-over panel muncul (tidak navigate away)
2. Preview rendered menggunakan `varExamples()` sebagai nilai contoh, dengan render WA formatting (*bold*, _italic_)
3. Input nomor tujuan (pre-fill dari `auth()->user()->phone_number`, bisa diedit)
4. Disclaimer: *"Pesan uji — tidak masuk kuota bulanan, tidak dicatat sebagai notifikasi operasional, diberi label 'Uji' di log."*
5. Tombol "Kirim Sekarang ke [nomor]"

### 7.2 Rate Limit Test-Send

Max 5 test-send per jam per admin. Redis key: `wa_test_limit:{userId}:{YYYY-MM-DD-HH}`.

Jika limit tercapai: *"Batas uji kirim tercapai (5/jam). Coba lagi dalam [X] menit."*

### 7.3 Log Entry

`WaSendLog` dibuat dengan:
- `is_test = true` (migration baru: kolom boolean, default false)
- `status` normal (pending → sent/failed)
- Badge khusus `Uji` di log page (warna gray/neutral)

Test-send **tidak masuk** ke monthly quota counter.

Test-send **tidak kena** per-recipient cooldown.

---

## Section 8 — Database Migrations

| Migration | Perubahan |
|-----------|-----------|
| `add_retried_from_log_id_to_wa_send_logs` | Kolom `retried_from_log_id` nullable FK self-ref |
| `add_is_test_to_wa_send_logs` | Kolom `is_test boolean default false` |
| `add_wa_opt_out_to_users` | Kolom `wa_opt_out boolean default false` |
| `add_default_admin_data_edited_rule` | Insert default rule untuk event AdminDataEdited |

---

## Section 9 — System Settings (Tambahan Keys)

| Key | Default | Keterangan |
|-----|---------|------------|
| `wa_monthly_cap` | `1000` | Batas pesan/bulan dari Fonnte |
| `wa_quota_warning_threshold` | `300` | Sisa pesan untuk trigger warning |
| `wa_stagger_seconds` | `5` | Delay antar pesan dalam bulk dispatch |
| `wa_cooldown_hours` | `6` | Cooldown per nomor penerima |

---

## Section 10 — Testing Checklist

- [ ] `only_incomplete` condition: unit sudah lengkap tidak menerima reminder
- [ ] Quota counter increment saat log pending dibuat, tidak decrement saat gagal
- [ ] Priority tier: saat sisa < 50, tier-2 di-skip, tier-1 tetap jalan
- [ ] Retry: log asli tetap `failed`, log baru dengan `retried_from_log_id`
- [ ] Max 3 retry: attempt ke-4 tidak dispatch
- [ ] Per-recipient cooldown: PIC yang dapat WA dari Rule A tidak dapat dari Rule B dalam 6 jam
- [ ] Circuit breaker: open setelah >10 failures dalam 1 jam
- [ ] Test-send: tidak masuk quota, tidak kena cooldown, `is_test = true`
- [ ] Test-send rate limit: attempt ke-6 dalam 1 jam diblokir
- [ ] Stagger: bulk send 10 unit, job ke-2 dispatch 5 detik setelah ke-1
- [ ] Badge status Indonesia konsisten di tabel dan filter
- [ ] Opt-out: user dengan `wa_opt_out = true` tidak menerima notifikasi via rule
- [ ] `dispatchDirect()` tidak kena cooldown dan bisa kirim ke opt-out user
- [ ] Warning banner muncul saat sisa < 300

---

## Implementation Order

**Fase 1 — Foundation (critical fixes):**
1. Centralisasi service + fix ADR-008 bypass + phone normalization
2. Implement `only_incomplete` condition
3. Migration: `retried_from_log_id`, `is_test`, `wa_opt_out`, default AdminDataEdited rule
4. System Settings keys tambahan

**Fase 2 — Anti-ban & reliability:**
5. Monthly quota tracker (Redis + counter)
6. Priority tier enforcement
7. Stagger bulk dispatch
8. Per-recipient cooldown
9. Circuit breaker
10. Auto-retry (recoverable errors only)

**Fase 3 — UX overhaul:**
11. Log page redesign (summary cards, badge Indonesia, pesan preview, retry button, tree view)
12. Monitoring modal rendered preview + disclaimer
13. Rules list kolom display fix
14. WA Readiness Indicator di monitoring table
15. Quota warning banner di WA pages

**Fase 4 — Test-send:**
16. Test-send slide-over UI di template edit
17. Test-send rate limiter
18. Test-send log dengan is_test flag

**Fase 5 — User opt-out:**
19. Toggle opt-out di profil user Unit panel
