# ADR-010 — Security Baseline SIMUTU
**Tanggal:** 2026-03-26
**Status:** Accepted

---

## Konteks

SIMUTU mengelola data operasional sensitif Rumah Sakit Prima Medika — indikator mutu, identitas staf, struktur unit internal, dan data yang digunakan untuk akreditasi KARS. Meskipun bukan sistem rekam medis pasien, kebocoran atau kehilangan data dapat berdampak langsung pada reputasi RS dan proses akreditasi.

SIMUTU di-host di server on-premise RS Prima Medika. Konteks ini membawa risiko spesifik: server fisik di lingkungan RS, dikelola IT internal RS, dan rentan terhadap ancaman yang umum menyerang fasilitas kesehatan.

Dokumen ini menetapkan security baseline yang wajib dipenuhi sebelum go-live v1, sebagai kontrak teknis implementasi.

---

## Keputusan

---

### 1. Password Hashing — Argon2id

**Keputusan:** Gunakan **Argon2id** sebagai algoritma hashing password, bukan bcrypt (Laravel default).

**Alasan:** Argon2id adalah pemenang Password Hashing Competition (PHC) dan direkomendasikan OWASP untuk aplikasi baru. Lebih tahan terhadap GPU brute-force dan side-channel attack dibanding bcrypt.

**Implementasi:**
```php
// config/hashing.php
'driver' => 'argon2id',

'argon' => [
    'memory' => 65536,   // 64MB
    'threads' => 1,
    'time' => 4,
],
```

**Kapan berlaku:** Sejak migration dan seeder pertama. Password yang sudah ada di-rehash otomatis saat user login berikutnya (Laravel handle ini via rehash on login).

---

### 2. Local Storage — Auth-Gated Download (bukan lagi R2)

**Update 2026-07-05:** Rencana awal (R2 private bucket + signed URL) dibatalkan — lihat `006-file-storage-local.md`. File export sekarang di `storage/app/private/`, diakses hanya via endpoint Laravel `/exports/{id}/download` yang cek auth + ownership (ADR-018), bukan signed URL S3-style.

**Keputusan:** File export (PDF, Excel) tidak pernah diakses via URL statis. Semua download hit endpoint Laravel yang verifikasi sesi login + kepemilikan record export terlebih dahulu.

**Alasan:** File laporan berisi data indikator mutu unit RS — tidak boleh diakses oleh siapapun yang kebetulan punya URL. Karena disk local tidak punya bucket policy seperti S3/R2, proteksi sepenuhnya bergantung pada auth check di level aplikasi (bukan storage layer) — ini yang membuat endpoint `/exports/{id}/download` (bukan link langsung ke file) menjadi wajib, bukan opsional.

**Implikasi:** Tombol "Download" di UI hit endpoint Laravel dulu (cek `auth()->id() === $export->user_id` atau role yang berwenang), baru stream file dari `storage/app/private/`. Tidak ada TTL seperti signed URL R2 — kontrol akses murni per-request.

---

### 3. Security Headers di Nginx

**Keputusan:** Semua response dari Nginx menyertakan security headers berikut.

**Implementasi di Nginx config:**
```nginx
add_header X-Frame-Options "SAMEORIGIN" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-XSS-Protection "1; mode=block" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;
add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:;" always;
```

**Catatan CSP:** `unsafe-inline` diperlukan untuk Filament/Alpine.js/Livewire. Ini trade-off yang diterima untuk kompatibilitas dengan framework.

---

### 4. Docker — Non-Root User

**Keputusan:** Container `app` (PHP-FPM) berjalan sebagai **non-root user**.

**Alasan:** Jika container berhasil di-compromise, attacker tidak langsung punya akses root ke host. Prinsip least privilege.

**Implementasi di Dockerfile:**
```dockerfile
FROM php:8.5-fpm-alpine

# ... install dependencies ...

RUN addgroup -g 1000 appgroup \
    && adduser -u 1000 -G appgroup -s /bin/sh -D appuser \
    && chown -R appuser:appgroup /var/www/html

USER appuser
```

---

### 5. Database — Tidak Exposed ke Host

**Keputusan:** PostgreSQL hanya accessible dalam Docker internal network — tidak ada port binding ke host di production.

**Alasan:** Port 5432 yang terbuka ke host adalah attack surface yang tidak perlu.

**Implementasi:**
```yaml
# Development — boleh expose untuk debugging via TablePlus dll
db:
  ports:
    - "127.0.0.1:5432:5432"  # hanya localhost

# Production (docker-compose.prod.yml) — tidak ada port binding
db:
  expose:
    - "5432"  # hanya accessible dalam Docker network
```

---

### 6. Session Security

**Keputusan:** Session dikonfigurasi dengan flag keamanan penuh di production.

**Implementasi:**
```php
// config/session.php
'secure' => env('SESSION_SECURE_COOKIE', false),  // true di production
'http_only' => true,
'same_site' => 'lax',
```

**Di `.env` production:**
```
SESSION_SECURE_COOKIE=true
SESSION_LIFETIME=120
```

---

### 7. Log — Tidak Mencatat Data Sensitif

**Keputusan:** Log tidak boleh mencatat password, token, nomor WA, atau nilai field sensitif.

**Implementasi:**
```php
// Model User
protected $hidden = [
    'password',
    'remember_token',
    'phone_number',
];
```

```php
// Job error log — hanya context, bukan payload penuh
Log::error('ExportLaporanExcelJob gagal', [
    'unit_id' => $this->unitId,
    'tahun'   => $this->tahun,
    'bulan'   => $this->bulan,
    'user_id' => $this->requestedBy,
    'error'   => $e->getMessage(),
    // ❌ Jangan: 'payload' => $this->allData
]);
```

**Laravel Telescope** — aktif hanya di `local` dan `staging`. **Tidak aktif di production.**

---

### 8. Dependency Vulnerability Audit di CI/CD

**Keputusan:** Pipeline GitLab CI menjalankan `composer audit` di setiap push ke `develop` dan `main`.

**Implementasi di `.gitlab-ci.yml`:**
```yaml
security-audit:
  stage: test
  script:
    - composer audit
  allow_failure: false
```

Pipeline gagal jika ada vulnerability kritis — tidak bisa merge ke main.

---

### 9. `.env` dan Secrets Management

**Keputusan:** `.env` tidak pernah masuk Git. Nilai sensitif di `.env.example` harus kosong.

```bash
# .env.example — key ada, nilai kosong
FONNTE_API_KEY=
DB_PASSWORD=
BACKUP_ARCHIVE_PASSWORD=
```

Di production: `.env` di-set manual di server atau via GitLab CI/CD protected variables.

---

### 10. Rate Limiting — Tidak Hanya di Login

**Keputusan:** Rate limiting diterapkan di semua endpoint yang berpotensi di-abuse.

| Endpoint | Limit | Alasan |
|----------|-------|--------|
| Login | 5x gagal → lock 10 menit | Sudah di PRD |
| Export PDF/Excel | 10 request/menit per user | Cegah server overload |
| Kirim WA reminder | 5 request/menit per user | Cegah kuota Fonnte habis |

---

### 11. Backup & Disaster Recovery

**Update 2026-07-05:** Keputusan awal (backup ke Cloudflare R2, off-site) **dibatalkan**. SIMUTU pakai backup **local-only** ke `storage/app/backups/` di server yang sama — lihat [`006-file-storage-local.md`](006-file-storage-local.md). Ini keputusan sadar, bukan kelalaian: skala RS Prima Medika (satu fasilitas) dinilai belum butuh kompleksitas off-site storage. Konsekuensinya didokumentasikan eksplisit di bawah, bukan disembunyikan.

**Konteks:** Server on-premise RS Prima Medika rentan terhadap berbagai skenario kegagalan — dari hardware failure biasa hingga ransomware yang menjadi ancaman utama fasilitas kesehatan secara global.

---

#### Skenario Kegagalan & Respons

| Skenario | Dampak | Respons |
|----------|--------|---------|
| Server mati sementara (listrik, restart) | ✅ Aman — Docker volume tetap di disk | `docker compose up` → kembali normal |
| Disk server rusak total | ❌ Data **dan backup** hilang bersamaan (co-located) | Tidak ada — mitigasi: RAID di level disk (lihat di bawah) |
| Disk penuh saat PostgreSQL write | ❌ Database bisa corrupt | Monitor disk, alert > 80% |
| Docker volume corrupt | ❌ Data tidak terbaca, backup di volume yang sama ikut berisiko | Restore dari backup terakhir jika volume backup masih utuh |
| Bencana fisik (kebakaran, banjir) | ❌ Server, disk, **dan backup** hilang bersamaan | Tidak ada mitigasi otomatis — **risiko yang diterima** per keputusan 2026-07-05 |
| Human error (salah hapus data) | ❌ Data terhapus | Restore dari backup local terbaru (kalau belum ikut terhapus) |
| **Ransomware** | ❌ Data dan backup di server yang sama berisiko ikut terenkripsi | **Tidak ada proteksi off-site** — risiko yang diterima per keputusan 2026-07-05 |

**Catatan Ransomware & Risiko yang Diterima:** RS adalah target utama ransomware secara global. Sebelumnya, mitigasi utamanya adalah backup ke cloud terpisah (R2). Setelah keputusan pindah ke local-only, backup **tidak lagi terlindungi dari skenario yang mengenai seluruh server** (ransomware yang mengenkripsi seluruh disk, kebakaran, dsb). Mitigasi yang tersisa: RAID di level disk (lihat rekomendasi IT RS di bawah), dan opsional IT RS bisa menyalin `storage/app/backups/` secara manual ke media lain jika risk appetite berubah di kemudian hari.

---

#### Strategi Backup — Spatie Laravel Backup ke Local Storage

**Package:** `spatie/laravel-backup` — battle-tested, handle pg_dump secara aman. Sudah terinstall dan dikonfigurasi (lihat `config/backup.php` — implementasi aktual, bukan draft).

**Konfigurasi `config/backup.php` (ringkas):**
```php
return [
    'backup' => [
        'name' => 'simutu',
        'source' => [
            'databases' => ['pgsql'],
        ],
        'destination' => [
            'disks' => ['local'],
        ],
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
    ],

    'cleanup' => [
        'defaultStrategy' => [
            'keepAllBackupsForDays' => 7,
            'keepDailyBackupsForDays' => 30,
            'keepWeeklyBackupsForWeeks' => 8,
            'keepMonthlyBackupsForMonths' => 4,
        ],
    ],

    'notifications' => [
        // Email tidak dipakai di SIMUTU — semua channel notifikasi kosong.
        // Cek status backup manual via `php artisan backup:list` atau Horizon log.
    ],
];
```

**Jadwal Scheduler (`routes/console.php`):**
```php
Schedule::command('backup:clean')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:45')->withoutOverlapping();
// TODO: Schedule::command('backup:monitor')->dailyAt('03:00'); — belum dijadwalkan
```

---

#### Prosedur Recovery

```bash
# 1. Siapkan server baru (atau server yang sama setelah insiden non-total), install Docker, clone repo
git clone <repo> && cd simutu

# 2. Jalankan container database
docker compose up -d db

# 3. Ambil file backup terbaru dari storage/app/backups/
#    (kalau server/disk hilang total, backup ini ikut hilang — lihat catatan risiko di atas)

# 4. Restore database
gunzip -c simutu_YYYY-MM-DD.sql.gz | \
  docker compose exec -T db psql -U simutu simutu

# 5. Jalankan semua container
docker compose up -d

# 6. Verifikasi data di aplikasi
```

**Estimasi downtime:** 30 menit – 2 jam (asumsi backup masih ada dan bisa diakses).

---

#### Yang Harus Dikomunikasikan ke IT RS

| Rekomendasi | Alasan |
|-------------|--------|
| UPS (Uninterruptible Power Supply) | Cegah mati mendadak → PostgreSQL corrupt |
| RAID 1 atau RAID 5 | Satu disk rusak → data **dan backup** tetap ada di disk lain (mitigasi utama sejak backup local-only) |
| Monitor disk usage, alert > 80% | Disk penuh → PostgreSQL bisa corrupt saat write |
| Patch OS dan software rutin | Ransomware sering masuk via vulnerability yang sudah ada patch-nya |
| Segmentasi jaringan server | Server SIMUTU tidak dalam satu jaringan dengan workstation umum RS |
| (Opsional) Salin `storage/app/backups/` ke media lain secara berkala | Satu-satunya cara mendapat proteksi off-site tanpa R2, kalau risk appetite RS berubah |

---

#### SOP Minimal untuk Operator IT RS

1. **Jangan jalankan** `docker compose down -v` — menghapus semua data database
2. **Stop sistem:** `docker compose stop`
3. **Restart:** `docker compose restart`
4. **Sebelum restart server:** `docker compose stop` → restart → `docker compose up -d`
5. **Backup otomatis** tiap pukul 02:45 — verifikasi keberadaan file di `storage/app/backups/` secara berkala (tidak ada alert otomatis sampai `backup:monitor` dijadwalkan)
6. **Jika curiga backup gagal** — cek manual via `php artisan backup:list`, tidak ada notifikasi email/otomatis

---

## Audit Temuan — 2026-05-01

Audit menyeluruh dilakukan terhadap implementasi aktual. Berikut gap yang ditemukan:

### 🔴 Critical

**C4. Direktur bisa CRUD WaTemplate dan WaNotificationRule**

`WaTemplateResource` dan `WaNotificationRuleResource` tidak punya `canCreate`/`canEdit`/`canDelete` dan tidak pakai trait `DirekturReadonly`. Direktur dapat membuat, mengubah, dan menghapus template WA dan aturan notifikasi — padahal direktur seharusnya view-only di seluruh admin panel.

```php
// Fix — tambahkan ke WaTemplateResource dan WaNotificationRuleResource:
use App\Filament\Admin\Concerns\DirekturReadonly;

class WaTemplateResource extends Resource
{
    use DirekturReadonly;
    ...
}
```

**C5. Direktur bisa edit DailyInput dan kirim WA reminder via MonitoringPengisian**

`MonitoringPengisian` Filament Page tidak ada `canAccess()` restriction. Livewire component `app/Livewire/Admin/MonitoringPengisian.php` — method `saveEdit()` (edit daily input langsung ke DB) dan action "Kirim Reminder WA" tidak ada role check.

Direktur dapat:
1. Edit daily input unit manapun melalui admin edit flow
2. Dispatch `SendWaMessageJob` ke unit manapun

```php
// Fix 1 — MonitoringPengisian Filament Page:
public static function canAccess(): bool
{
    return auth()->user()->hasRole('admin');
}

// Fix 2 — MonitoringPengisian Livewire component, method saveEdit():
public function saveEdit(): void
{
    if (! auth()->user()->hasRole('admin')) {
        $this->addError('editGeneral', 'Tidak diizinkan.');
        return;
    }
    // ...
}
```

**C6. `User::logAll()` mencatat password hash ke `activity_log`**

`User` model: `LogOptions::defaults()->logAll()->logOnlyDirty()`. `logAll()` log semua attribute model termasuk `password` dan `signature_path`. Saat admin reset password atau user ganti password, Argon2id hash ditulis ke tabel `activity_log`. `$hidden = ['password']` hanya mencegah serialisasi JSON, tidak mencegah Spatie Activitylog membacanya dari attribute langsung.

Dampak: siapa pun dengan akses read ke DB dapat extract semua hash password yang pernah diubah.

```php
// Fix — app/Models/User.php:
return LogOptions::defaults()
    ->logAll()
    ->logOnlyDirty()
    ->dontLogIfAttributesChangedOnly(['remember_token', 'updated_at'])
    ->dontLog(['password', 'signature_path']);
```

**C7. Tidak ada audit trail auth events (login/logout/failed)**

Spatie Activitylog hanya log model events. Login sukses, login gagal, logout, dan IP asal tidak dicatat di mana pun. Untuk konteks RS (akreditasi KARS), audit trail "siapa login jam berapa dari IP mana" adalah persyaratan.

```php
// Fix — tambah listener di EventServiceProvider atau bootstrap/app.php:
Event::listen(Login::class, fn ($e) => activity('auth')
    ->causedBy($e->user)
    ->withProperties(['ip' => request()->ip(), 'user_agent' => request()->userAgent()])
    ->log('login'));

Event::listen(Failed::class, fn ($e) => activity('auth')
    ->withProperties(['ip' => request()->ip(), 'email' => $e->credentials['email'] ?? null])
    ->log('login_failed'));

Event::listen(Logout::class, fn ($e) => activity('auth')
    ->causedBy($e->user)
    ->withProperties(['ip' => request()->ip()])
    ->log('logout'));
```

**C1. `APP_DEBUG=true` di `.env`**
Stack trace expose ke browser jika ada error. Harus `APP_DEBUG=false` sebelum deploy production.

**C2. Download route `/export/download` tidak ada auth check**
```php
Route::get('/export/download', ...)->middleware(['web']); // bukan 'auth'
```
Siapa pun dengan URL + valid timestamp bisa download laporan. Fix via ADR-018 (route baru `/exports/{id}/download` dengan auth + ownership check).

**C3. `StoreDailyInputRequest` tidak ada `authorize()`**
Unit_operator bisa forge `mapping_id` milik unit lain dan inject data ke sana. UnitScope hanya protect read queries, tidak protect write via FormRequest.

```php
// Wajib ditambahkan:
public function authorize(): bool
{
    $mapping = IndicatorUnitMapping::find($this->mapping_id);
    return $mapping && auth()->user()->units->pluck('id')->contains($mapping->unit_id);
}
```

### 🟡 Medium

**M1. Security headers di nginx BELUM diimplementasi**
`docker/nginx/default.conf` tidak ada satu pun security header. ADR ini mendefinisikan headers tapi belum di-apply ke config aktual.

**M2. `SESSION_SECURE_COOKIE` tidak di-set**
`config/session.php` — `'secure' => env('SESSION_SECURE_COOKIE')` → null → false. Cookie bisa dikirim via HTTP. Wajib set `SESSION_SECURE_COOKIE=true` di `.env` production.

**M3. `AtlRecord` dan `DailyInput` tidak punya `UnitScope`**
`SubmissionPeriod`, `IndicatorUnitMapping`, `PdsaRecord` — semua punya `#[ScopedBy([UnitScope::class])]`. `AtlRecord` dan `DailyInput` tidak — mengandalkan manual filter di resource. Rentan jika ada query baru yang lupa filter.

**M4. `withoutGlobalScopes` di unit panel PDSA Resource**
`Unit/Resources/PdsaRecordResource.php` bypass UnitScope lalu filter manual. Pattern inkonsisten — developer baru bisa menambah query tanpa `whereIn unit_id`.

**M5. Nginx hanya listen port 80 — tidak ada HTTPS**
Production harus force HTTPS. Tambah port 443 + redirect 80 → 443 di nginx config.

### 🟡 Low

**L1. `server_tokens` nginx tidak di-off**
Nginx expose versi server di response header. Tambah `server_tokens off;`.

**L2. Export tidak ada rate limit**
User bisa dispatch puluhan export job sekaligus (resource exhaustion). Implementasi via ADR-018.

**L3. Signing audit log tidak terstruktur**
Saat admin sign atas nama direktur, Spatie Activitylog mencatat perubahan model tapi tidak mencatat siapa yang input password, dari IP mana, jam berapa secara terstruktur. Tambah explicit audit log di `SignExportJob`.

**L4. `signature_path` ikut di-log di `activity_log`**
`User::logAll()` mencatat perubahan `signature_path`. Path file tanda tangan tersimpan di log — bisa digunakan untuk construct URL akses file jika storage tidak properly protected. Fix bersama C6 (`dontLog(['password', 'signature_path'])`).

---

### 🔴 Critical (Infrastructure)

**C8. `POSTGRES_PASSWORD: rsprimamedika` hardcoded di `docker-compose.yml`**

```yaml
# docker-compose.yml:49
environment:
  POSTGRES_PASSWORD: rsprimamedika
```

Plain-text password DB hardcoded di file yang di-commit ke version control. Siapa pun dengan akses repo mendapatkan credential DB RS Prima Medika. Jika `docker-compose.yml` bocor (repo public, screenshot, shared file), DB langsung bisa diakses.

**Fix:** Gunakan env interpolation dari `.env` (tidak di-commit):
```yaml
POSTGRES_PASSWORD: ${POSTGRES_PASSWORD}
POSTGRES_USER: ${POSTGRES_USER}
POSTGRES_DB: ${POSTGRES_DB}
```

**C9. `APP_ENV=local` hardcoded di `docker-compose.yml`**

```yaml
environment:
  - APP_ENV=local
```

Container selalu jalan sebagai `local` bahkan di production server. Dampak: Telescope aktif di production, Laravel cache dan optimization tidak optimal, debug behavior enabled.

**Fix:**
```yaml
environment:
  - APP_ENV=${APP_ENV:-local}
```

### 🟡 Medium (Infrastructure & Logging)

**M6. `LOG_LEVEL=debug` default di `.env.example`**

Fresh install copy `.env.example` ke `.env` → production jalan dengan `LOG_LEVEL=debug`. SQL queries, request bodies, stack traces masuk ke log file. Data sensitif berpotensi ter-log.

**Fix:** `LOG_LEVEL=warning` di `.env.example`. Dev set `debug` secara eksplisit.

**M7. `LOG_STACK=single` — log file tidak di-rotate**

`storage/logs/laravel.log` tumbuh selamanya. Di production, disk penuh menyebabkan seluruh aplikasi gagal write log (dan possibily crash). Tidak ada alerting.

**Fix:**
```bash
LOG_STACK=daily
LOG_DAILY_DAYS=30
```

**M8. `activity_log` tidak di-prune — pertumbuhan tidak terkontrol**

`DailyInput` menggunakan `logAll()->logOnlyDirty()`. Setiap create/update DailyInput = 1-2 log entries. Estimasi: 20 unit × 20 indikator × 365 hari = **~146.000 entries/tahun** dari satu model saja. Tanpa pruning, tabel ini menjadi query bottleneck setelah 2-3 tahun.

Spatie Activitylog punya `artisan activitylog:clean` tapi tidak dijadwalkan di `routes/console.php`.

**Fix:**
```php
// routes/console.php
Schedule::command('activitylog:clean --days=365')->monthly();
```

**M9. Redis tanpa password di Docker network**

Redis berjalan tanpa `--requirepass`. Jika container lain di network yang sama compromised, Redis (termasuk queue job data dan cache) dapat diakses tanpa autentikasi.

**Fix:**
```yaml
redis:
  command: redis-server --requirepass ${REDIS_PASSWORD}
```

---

## Ringkasan — Security Checklist

> **Catatan 2026-07-05:** Tabel ini belum di-reverifikasi menyeluruh sesi ini (fokus sesi ini adalah menghapus referensi R2 & email). Beberapa item di bawah kemungkinan sudah ✅ di kode saat ini tapi masih tertulis ❌/⏳ (misal: item 3 security headers dan item 19 `server_tokens` — sudah ✅ dikonfirmasi ada di `docker/nginx/default.conf`, lihat `docs/ops/production-checklist.md` Layer 3). Item 2 dan 12 sudah diupdate (R2 dibatalkan). Rekomendasi: audit ulang tabel ini secara menyeluruh di sesi terpisah.

| # | Item | Layer | Prioritas | Status |
|---|------|-------|-----------|--------|
| 1 | Argon2id password hashing | Aplikasi | 🔴 Wajib | ✅ Done |
| 2 | ~~R2 private bucket + signed URL~~ Auth-gated download (local storage) | Infrastruktur | 🔴 Wajib | ✅ Done — `/exports/{id}/download` (ownership check, ADR-018) |
| 3 | Security headers Nginx | Infrastruktur | 🔴 Wajib | ⚠️ Belum diverifikasi ulang sesi ini — kemungkinan sudah ✅, cek `docs/ops/production-checklist.md` Layer 3 |
| 4 | Docker non-root user | Infrastruktur | 🔴 Wajib | ⏳ Belum diverifikasi |
| 5 | PostgreSQL tidak exposed ke host | Infrastruktur | 🔴 Wajib | ✅ Done |
| 6 | Session secure + http_only + samesite | Aplikasi | 🔴 Wajib | ⚠️ Partial (secure cookie belum di-.env) |
| 7 | Log tidak catat data sensitif | Aplikasi | 🔴 Wajib | ✅ Done |
| 8 | `composer audit` di CI/CD | CI/CD | 🔴 Wajib | ⏳ Belum diverifikasi |
| 9 | `.env` tidak di-commit | Ops | 🔴 Wajib | ✅ Done |
| 10 | Rate limiting export + WA | Aplikasi | 🟡 Penting | ❌ Belum (ADR-018) |
| 11 | Backup harian (local storage, bukan R2 — lihat section 11) | Ops | 🔴 Wajib | ✅ Terjadwal (`backup:run` dailyAt 02:45) |
| 12 | ~~R2 token terpisah (write/read)~~ | Ops | — | **N/A** — R2 dibatalkan 2026-07-05, tidak relevan lagi |
| 13 | SOP operator IT RS | Ops | 🟡 Penting | ✅ Documented |
| 14 | `APP_DEBUG=false` di production | Aplikasi | 🔴 Wajib | ❌ Saat ini `true` |
| 15 | Download route auth check | Aplikasi | 🔴 Wajib | ❌ ADR-018 |
| 16 | `StoreDailyInputRequest::authorize()` | Aplikasi | 🔴 Wajib | ❌ Missing |
| 17 | `AtlRecord` + `DailyInput` UnitScope | Aplikasi | 🟡 Penting | ❌ Missing |
| 18 | HTTPS di nginx (port 443) | Infrastruktur | 🟡 Penting | ❌ Missing |
| 19 | `server_tokens off` nginx | Infrastruktur | 🟡 Low | ❌ Missing |
| 20 | `DirekturReadonly` di WaTemplateResource + WaNotificationRuleResource | Aplikasi | 🔴 Wajib | ❌ Missing (C4) |
| 21 | Role check di MonitoringPengisian (Page + Livewire `saveEdit`) | Aplikasi | 🔴 Wajib | ❌ Missing (C5) |
| 22 | `User::dontLog(['password', 'signature_path'])` | Aplikasi | 🔴 Wajib | ❌ Missing (C6) |
| 23 | Auth event logging (login/logout/failed) | Aplikasi | 🔴 Wajib | ❌ Missing (C7) |
| 24 | `POSTGRES_PASSWORD` via env var, bukan hardcoded | Infrastruktur | 🔴 Wajib | ❌ Hardcoded (C8) |
| 25 | `APP_ENV` via env var di docker-compose | Infrastruktur | 🔴 Wajib | ❌ Hardcoded `local` (C9) |
| 26 | `LOG_LEVEL=warning` di `.env.example` | Ops | 🟡 Penting | ❌ Saat ini `debug` (M6) |
| 27 | Log rotation `daily` + 30 hari | Ops | 🟡 Penting | ❌ Saat ini `single` (M7) |
| 28 | `activitylog:clean` dijadwalkan | Ops | 🟡 Penting | ❌ Missing (M8) |
| 29 | Redis `--requirepass` | Infrastruktur | 🟡 Penting | ❌ Missing (M9) |
| 30 | Signing audit log terstruktur | Aplikasi | 🟡 Low | ❌ ADR-018 |

---

## Yang Tidak Diterapkan dan Alasannya

| Item | Alasan |
|------|--------|
| 2FA (Two-Factor Auth) | Sistem internal RS, tidak diminta PRD, tambah friction tanpa benefit signifikan di skala ini |
| Enkripsi data at rest di DB | Overkill untuk single RS — HTTPS + akses terbatas + RBAC sudah cukup |
| CORS policy | Tidak ada REST API publik (ADR-005) — tidak relevan |
| WAF (Web Application Firewall) | Di luar scope v1 — bisa dipertimbangkan di v2 |
| Antivirus/EDR di server | Urusan IT RS, bukan scope aplikasi SIMUTU |

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-005](005-no-rest-api-filament-server-side.md) | Tidak ada REST API → tidak perlu CORS, token API per user |
| [ADR-008](008-software-engineering-principles.md) | Prinsip 6 (Fail Fast) dan 7 (Defensive Programming) berlaku untuk security layer |
| [ADR-002](002-queue-vs-synchronous-operations.md) | Export via Queue — rate limiting di endpoint dispatch, bukan di job itu sendiri |
