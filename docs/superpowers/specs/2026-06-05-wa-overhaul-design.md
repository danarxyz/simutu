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
    string $triggerLabel,  // untuk audit log, contoh: "user_deactivated"
    bool $force = false,   // harus eksplisit true untuk bypass opt-out
): WaSendLog
```

`$force = true` wajib dipass secara eksplisit untuk kirim ke user yang opt-out. Jika false (default) dan user opt-out, service skip dan return null. Log entry untuk forced send mencatat `forced_send = true` (kolom migration baru).

**Refactor caller yang bypass:**
- `MonitoringPengisian.php` (Livewire) — `sendWaReminder()` → pindah ke `dispatchDirect()`
- `MonitoringPengisian.php` (Filament Page) — bulk send → tetap via `dispatchForUnit()`, stagger ditambah di sini
- `EditUser.php` — notifikasi nonaktifkan user → `dispatchDirect()` tanpa `$force` (user masih aktif saat notif dikirim, opt-out tetap dihormati)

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

**`dispatchDirect()` dan opt-out:** hanya bisa bypass opt-out jika `$force = true` dipass secara eksplisit. Log entry mencatat `forced_send = true`. Caller di EditUser tidak perlu `$force` — opt-out tetap dihormati.

---

## Section 2 — Quota Management (Anti-ban Layer 1 & 2)

### 2.1 Monthly Quota Tracker

**Penyimpanan:** Redis key `wa_quota:YYYY-MM` (integer counter).

**Increment:** Counter naik 1 di dalam `SendWaMessageJob::handle()` setelah job **berhasil hit Fonnte API** (baik response sent maupun failed dari Fonnte) — bukan saat log pending dibuat. Ini memastikan kuota mencerminkan pesan yang benar-benar dikirimkan ke provider, bukan pesan yang dijadwalkan. Job yang crash sebelum hit Fonnte tidak memotong kuota.

**Default cap: 800** (bukan 1000) — buffer 20% untuk mengkompensasi rolling 30-hari Fonnte vs calendar month Redis. Admin bisa ubah via System Settings ke 1000 jika butuh, tapi default konservatif.

**Setting di System Settings:**
- `wa_monthly_cap` — default **800** (bukan 1000), configurable admin
- `wa_quota_warning_threshold` — default 300 (sisa), configurable

### 2.2 Priority Tier

| Tier | Events | Behavior saat kuota sisa < threshold |
|------|--------|---------------------------------------|
| 1 — Kritis | `RevisionRequestSubmitted`, `SubmissionLocked` | Selalu kirim, bypass quota check |
| 2 — Penting | `GracePeriodReminder`, `SubmissionOpened`, `AdminDataEdited` | Kirim jika sisa > 50 |
| 3 — Manual | Manual reminder dari Monitoring | Muncul konfirmasi kuota sebelum dispatch |

Saat kuota sisa < 50: Tier 2 di-pause, Tier 3 diblokir dengan notif ke admin.

### 2.3 Konfirmasi Kuota saat Bulk Manual Send

Di modal monitoring, sebelum kirim ke N unit, tampilkan:
> *"Ini akan menggunakan 20 dari 247 kuota tersisa bulan ini (total sudah terpakai: 553/800). Lanjutkan?"*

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

**Tier-1 events bypass stagger** — dispatch langsung tanpa delay, termasuk saat circuit breaker open. Ini memastikan `RevisionRequestSubmitted` dan `SubmissionLocked` tidak tertahan oleh antrian bulk.

### 3.2 Per-Recipient Cooldown Global

Di `WaNotificationService::processRecipient()` sebelum create log:

```php
$cooldownKey = "wa_cooldown:{$phone}";
if (Redis::exists($cooldownKey)) {
    Log::info("WA skipped (cooldown): {$phone}");
    return; // silent skip, tidak buat log entry
}
```

Cooldown di-set di dalam `SendWaMessageJob::handle()` **setelah** Fonnte konfirmasi success (`status = sent`). Ini agar kegagalan kirim tidak memblokir retry ke nomor yang sama:

```php
// Di SendWaMessageJob::handle(), setelah $log->update(['status' => 'sent'])
Redis::setex("wa_cooldown:{$this->phone}", config('wa.cooldown_seconds', 21600), '1'); // default 6 jam
```

**Configurable:** `wa_cooldown_hours` di System Settings (default 6 jam).

**Pengecualian dari cooldown:** `dispatchDirect()` (ad-hoc), tier-1 events, dan test-send.

### 3.3 Circuit Breaker

Redis key `wa_circuit_open` (boolean, TTL 30 menit auto-close).

Trigger open: >10 failed dengan error `rate_limit_exceeded` atau `connection_error` dalam window 1 jam (counter: `wa_circuit_failures:YYYY-MM-DD-HH`, TTL 1 jam).

Behavior saat open:
- `dispatchForUnit()` skip tier-2 dan tier-3 — tidak dispatch, tidak buat log entry
- Tier-1 tetap dispatch langsung, tanpa stagger
- Admin dapat notifikasi in-app: *"Koneksi WA sedang bermasalah. Pengiriman otomatis ditunda 30 menit."*
- Auto-close setelah Redis TTL expire — tidak perlu manual reset

### 3.4 Idempotency Key (Anti Duplicate)

Berbeda dari cooldown (anti-spam cross-rule), idempotency key mencegah double-dispatch untuk rule yang sama jika scheduler overlap atau worker restart:

```php
// Di WaNotificationService::processRecipient(), sebelum create log pending
$idempotencyKey = "wa_sent:{$ruleId}:{$unitId}:{$phone}:{$periodKey}";
// $periodKey = date('Y-m-d') untuk event harian, 'Y-m' untuk event bulanan
if (Redis::exists($idempotencyKey)) {
    return; // sudah dispatch kombinasi ini hari ini
}
Redis::setex($idempotencyKey, 86400, '1'); // TTL 24 jam
```

Berlaku untuk: `GracePeriodReminder` (periodKey = hari), `SubmissionLocked`, `SubmissionOpened` (periodKey = bulan+unit).

Tidak berlaku untuk: `ManualReminder` (by design bisa kirim berkali-kali), `RevisionRequestSubmitted` (per event unik).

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

### 4.2 Retry Sebagai Log Entry Baru (Append-only)

Log asli tetap ada dengan status `failed` — audit trail tidak boleh diubah.

**Migration:** tambah kolom `retried_from_log_id` nullable FK ke `wa_send_logs.id` (self-referential).

Retry dispatch buat `WaSendLog` baru dengan `retried_from_log_id` = id log gagal.

**UI — Tree view retry attempts:** Di log table, row dengan status `failed` yang punya child retry dapat expand indicator (chevron). Expand menampilkan child row(s) indented dengan status masing-masing attempt.

### 4.3 Max Retry Attempts

Dibatasi max 3 retry attempts per original log:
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
│ Ini: 12         │  │ 3  [Lihat →]    │  │ ████████░░  247 / 800       │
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
| `is_test=true` (any status) | Uji | gray/neutral |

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
| Aksi | Retry button (hanya untuk failed recoverable, max retry belum tercapai) |

**Error message mapping:**
- `no_phone_number` → "Nomor WA tidak terdaftar"
- `no_pic` → "Unit tidak memiliki PIC"
- `rate_limit_exceeded` → "Batas kirim API tercapai"
- `connection_error: ...` → "Koneksi ke server WA gagal"

### 5.4 Retry Button per Row

Muncul hanya jika: status = `failed`, error recoverable, retry count < 3.

Klik → confirm modal singkat: *"Kirim ulang ke [nama] ([nomor])?"* → dispatch `SendWaMessageJob` baru → buat log baru dengan `retried_from_log_id`.

---

## Section 6 — Monitoring Modal + Rules Display Fix

### 6.1 Rendered Preview di Modal Monitoring

Preview otomatis render dengan data unit **pertama** yang dipilih di multi-select.

Di bawah preview:
> *"Preview berdasarkan unit pertama: **Instalasi Gawat Darurat**. Variabel akan disesuaikan per unit saat pengiriman."*

Jika unit pertama tidak punya PIC, tampilkan placeholder `[nama tidak tersedia]` dengan warna warning.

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

### 6.3 Edit Template Link

Buka tab baru (`target="_blank"`), label: *"Edit di tab baru ↗"*.

### 6.4 WA Readiness Indicator di Monitoring Table

Kolom ikon WA di tabel Monitoring Pengisian: hijau jika PIC unit punya `phone_number`, merah jika tidak. Tooltip menampilkan nama + nomor PIC atau pesan error.

---

## Section 7 — Test-Send Feature

### 7.1 UI

Tombol **"Kirim Uji"** di header action halaman edit template.

Flow:
1. Klik → slide-over panel (tidak navigate away)
2. Preview rendered pakai `varExamples()` dengan WA formatting
3. Input nomor tujuan (pre-fill dari `auth()->user()->phone_number`, bisa diedit)
4. Disclaimer: *"Pesan uji — tidak masuk kuota bulanan, tidak dicatat sebagai notifikasi operasional."*
5. Tombol "Kirim Sekarang ke [nomor]"

### 7.2 Rate Limit Test-Send

Max 5 test-send per jam per admin. Redis key: `wa_test_limit:{userId}:{YYYY-MM-DD-HH}`.

Error jika terlampaui: *"Batas uji kirim tercapai (5/jam). Coba lagi dalam [X] menit."*

Nomor invalid (format salah) → error human-readable: *"Format nomor tidak valid. Gunakan format 08xx atau 628xx."*

### 7.3 Log Entry

- `is_test = true`, `forced_send = false`
- Badge `Uji` (gray) di log page
- Tidak masuk quota counter
- Tidak kena cooldown
- Tidak kena idempotency key

---

## Section 8 — Database Migrations

| Migration | Perubahan |
|-----------|-----------|
| `add_retried_from_log_id_to_wa_send_logs` | `retried_from_log_id` nullable FK self-ref |
| `add_is_test_forced_send_to_wa_send_logs` | `is_test boolean default false`, `forced_send boolean default false` |
| `add_wa_opt_out_to_users` | `wa_opt_out boolean default false` |
| `add_default_admin_data_edited_rule` | Insert default rule untuk AdminDataEdited jika belum ada |

---

## Section 9 — System Settings (Tambahan Keys)

| Key | Default | Keterangan |
|-----|---------|------------|
| `wa_monthly_cap` | `800` | Cap efektif (konservatif, bukan angka Fonnte 1000) |
| `wa_quota_warning_threshold` | `300` | Sisa pesan untuk trigger warning |
| `wa_stagger_seconds` | `5` | Delay antar pesan dalam bulk dispatch |
| `wa_cooldown_hours` | `6` | Cooldown per nomor penerima |

---

## Section 10 — Testing Checklist

- [ ] `only_incomplete` condition: unit sudah lengkap tidak menerima reminder
- [ ] Quota counter increment hanya setelah job hit Fonnte API, bukan saat pending dibuat
- [ ] Priority tier: saat sisa < 50, tier-2 di-skip, tier-1 selalu kirim
- [ ] Tier-1 bypass stagger dan circuit breaker
- [ ] Retry: log asli tetap `failed`, log baru dengan `retried_from_log_id`
- [ ] Max 3 retry: attempt ke-4 tidak dispatch
- [ ] Per-recipient cooldown: PIC yang dapat WA dari Rule A tidak dapat dari Rule B dalam 6 jam
- [ ] Cooldown tidak ter-set saat job gagal di Fonnte — hanya saat sent
- [ ] Circuit breaker: open setelah >10 failures dalam 1 jam, auto-close setelah 30 menit TTL (tanpa manual reset)
- [ ] Idempotency key: scheduler yang jalan dua kali tidak mengirim duplikat
- [ ] Test-send: tidak masuk quota, tidak kena cooldown, tidak kena idempotency, `is_test = true`
- [ ] Test-send rate limit: attempt ke-6 dalam 1 jam diblokir
- [ ] Test-send nomor invalid: error human-readable
- [ ] Stagger: bulk send 10 unit, job ke-2 dispatch 5 detik setelah ke-1
- [ ] Badge status Indonesia konsisten di tabel dan filter
- [ ] Opt-out: user dengan `wa_opt_out = true` tidak menerima via rule
- [ ] `dispatchDirect()` dengan `$force = false` ke opt-out user: tidak terkirim
- [ ] `dispatchDirect()` dengan `$force = true` ke opt-out user: terkirim, `forced_send = true` di log
- [ ] Warning banner muncul saat sisa < 300
- [ ] Default quota cap di System Settings adalah 800

---

## Implementation Order

**Fase 1 — Foundation (critical fixes):**
1. Migrations: `retried_from_log_id`, `is_test`, `forced_send`, `wa_opt_out`, default AdminDataEdited rule
2. System Settings keys tambahan (wa_monthly_cap=800, wa_quota_warning_threshold, wa_stagger_seconds, wa_cooldown_hours)
3. Centralisasi service: `dispatchDirect()` dengan `$force`, phone normalization terpusat
4. Fix ADR-008 bypass di MonitoringPengisian (Livewire + Filament) dan EditUser
5. Implement `only_incomplete` condition di service

**Fase 2 — Anti-ban & reliability:**
6. Monthly quota tracker (Redis, increment di Job setelah hit Fonnte)
7. Priority tier enforcement + tier-1 bypass stagger & circuit breaker
8. Stagger bulk dispatch (configurable seconds)
9. Per-recipient cooldown (set di Job setelah sent)
10. Idempotency key untuk scheduler events
11. Circuit breaker (Redis TTL 30 menit, auto-close)
12. Auto-retry untuk recoverable errors (append-only log baru)

**Fase 3 — Test-send (QA tool untuk Fase 1-2):**
13. Test-send slide-over UI di template edit page
14. Test-send rate limiter (5/jam per admin, Redis)
15. Test-send phone validation dengan error human-readable

**Fase 4 — UX overhaul:**
16. Log page: summary cards (terkirim, gagal, quota progress bar)
17. Log page: badge status Indonesia, error message mapping
18. Log page: kolom pesan (truncated + expand modal)
19. Log page: retry button per row + tree view retry attempts
20. Quota warning banner di semua halaman WA
21. Monitoring modal: rendered preview + disclaimer unit pertama
22. Rules list: kolom penerima dan jadwal human-readable
23. WA Readiness Indicator di tabel Monitoring Pengisian
24. Edit Template link buka tab baru

**Fase 5 — User opt-out:**
25. Toggle opt-out di profil user Unit panel
