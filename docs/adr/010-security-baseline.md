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

### 2. Cloudflare R2 — Private Bucket + Signed URL

**Keputusan:** R2 bucket **private**. File export (PDF, Excel) diakses via **signed URL dengan TTL 5 menit**.

**Alasan:** File laporan berisi data indikator mutu unit RS — tidak boleh diakses oleh siapapun yang kebetulan punya URL. Public bucket berarti URL = akses tanpa auth.

**Implementasi:**
```php
// Saat generate download link
$url = Storage::disk('r2')->temporaryUrl(
    $path,
    now()->addMinutes(5),
);

return redirect($url);
```

**Implikasi:** Tombol "Download" di UI tidak langsung link ke R2 — tapi hit endpoint Laravel dulu yang generate signed URL, lalu redirect. Download hanya bisa dilakukan user yang sudah login dan punya hak akses.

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
R2_SECRET_ACCESS_KEY=
BACKUP_NOTIFICATION_EMAIL=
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

**Konteks:** Server on-premise RS Prima Medika rentan terhadap berbagai skenario kegagalan — dari hardware failure biasa hingga ransomware yang menjadi ancaman utama fasilitas kesehatan secara global.

---

#### Skenario Kegagalan & Respons

| Skenario | Dampak | Respons |
|----------|--------|---------|
| Server mati sementara (listrik, restart) | ✅ Aman — Docker volume tetap di disk | `docker compose up` → kembali normal |
| Disk server rusak total | ❌ Data hilang | Restore dari backup R2 terbaru |
| Disk penuh saat PostgreSQL write | ❌ Database bisa corrupt | Monitor disk, alert > 80% |
| Docker volume corrupt | ❌ Data tidak terbaca | Restore dari backup R2 terbaru |
| Bencana fisik (kebakaran, banjir) | ❌ Server dan disk hilang | Restore dari backup R2 ke server baru |
| Human error (salah hapus data) | ❌ Data terhapus | Restore dari backup R2 sebelum kejadian |
| **Ransomware** | ❌ Semua data di server terenkripsi | Restore dari backup R2 — aman karena R2 terpisah dari server |

**Catatan Ransomware:** RS adalah target utama ransomware secara global — sistem operasional kritikal + tekanan untuk bayar tebusan agar cepat pulih. Backup ke R2 (cloud terpisah dari server) adalah proteksi utama. Selama backup R2 aman, sistem bisa dipulihkan ke server baru tanpa harus bayar tebusan.

---

#### R2 API Token — Proteksi dari Ransomware

**Masalah:** Jika credentials R2 yang ada di `.env` server ikut dikompromis, ransomware bisa pakai credentials itu untuk hapus semua backup di R2.

**Keputusan:** Gunakan **dua API token R2 terpisah** dengan permission berbeda:

| Token | Permission | Lokasi |
|-------|-----------|--------|
| `R2_BACKUP_KEY` (write-only) | PUT, LIST — tidak bisa DELETE | `.env` di server |
| `R2_RESTORE_KEY` (read-only) | GET, LIST — tidak bisa DELETE/PUT | Disimpan **offline** (USB/dokumen fisik di RS) |

```bash
# .env server — hanya token write untuk upload backup
R2_ACCESS_KEY_ID=backup_write_only_key
R2_SECRET_ACCESS_KEY=backup_write_only_secret

# Token restore TIDAK ada di server — disimpan offline
# Dipakai hanya saat proses recovery
```

Dengan setup ini: ransomware yang kompromi server hanya punya akses write — tidak bisa hapus backup yang sudah ada di R2.

---

#### Strategi Backup — Spatie Laravel Backup ke R2

**Package:** `spatie/laravel-backup` — battle-tested, handle pg_dump secara aman, support notifikasi jika gagal.

```bash
composer require spatie/laravel-backup
php artisan vendor:publish --provider="Spatie\Backup\BackupServiceProvider"
```

**Konfigurasi `config/backup.php`:**
```php
return [
    'backup' => [
        'name' => 'simutu',
        'source' => [
            'databases' => ['pgsql'],
            'files' => ['include' => []],
        ],
        'destination' => [
            'disks' => ['r2'],
        ],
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
        'notifications' => [
            \Spatie\Backup\Notifications\Notifications\BackupHasFailed::class => ['mail'],
        ],
        'mail' => [
            'to' => env('BACKUP_NOTIFICATION_EMAIL'),
        ],
    ],
];
```

**Jadwal Scheduler:**
```php
Schedule::command('backup:run --only-db')->dailyAt('02:00');
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:monitor')->dailyAt('03:00');
```

---

#### Prosedur Recovery

```bash
# 1. Siapkan server baru, install Docker, clone repo
git clone <repo> && cd simutu

# 2. Jalankan container database
docker compose up -d db

# 3. Download backup terbaru dari R2 (gunakan R2_RESTORE_KEY yang disimpan offline)
# Pilih file backup terbaru dari bucket

# 4. Restore database
gunzip -c simutu_YYYY-MM-DD.sql.gz | \
  docker compose exec -T db psql -U simutu simutu

# 5. Jalankan semua container
docker compose up -d

# 6. Verifikasi data di aplikasi
```

**Estimasi downtime:** 30 menit – 2 jam.

---

#### Yang Harus Dikomunikasikan ke IT RS

| Rekomendasi | Alasan |
|-------------|--------|
| UPS (Uninterruptible Power Supply) | Cegah mati mendadak → PostgreSQL corrupt |
| RAID 1 atau RAID 5 | Satu disk rusak → data tetap ada di disk lain |
| Monitor disk usage, alert > 80% | Disk penuh → PostgreSQL bisa corrupt saat write |
| Patch OS dan software rutin | Ransomware sering masuk via vulnerability yang sudah ada patch-nya |
| Segmentasi jaringan server | Server SIMUTU tidak dalam satu jaringan dengan workstation umum RS |

---

#### SOP Minimal untuk Operator IT RS

1. **Jangan jalankan** `docker compose down -v` — menghapus semua data database
2. **Stop sistem:** `docker compose stop`
3. **Restart:** `docker compose restart`
4. **Sebelum restart server:** `docker compose stop` → restart → `docker compose up -d`
5. **Backup otomatis** tiap pukul 02:00 — verifikasi di R2 bucket jika perlu
6. **Jika backup gagal** — sistem kirim email notifikasi otomatis ke admin
7. **Token restore R2** disimpan offline (USB / dokumen fisik) — jangan simpan di server yang sama

---

## Ringkasan — Security Checklist

| # | Item | Layer | Prioritas |
|---|------|-------|-----------|
| 1 | Argon2id password hashing | Aplikasi | 🔴 Wajib |
| 2 | R2 private bucket + signed URL 5 menit | Infrastruktur | 🔴 Wajib |
| 3 | Security headers Nginx | Infrastruktur | 🔴 Wajib |
| 4 | Docker non-root user | Infrastruktur | 🔴 Wajib |
| 5 | PostgreSQL tidak exposed ke host (production) | Infrastruktur | 🔴 Wajib |
| 6 | Session secure + http_only + samesite | Aplikasi | 🔴 Wajib |
| 7 | Log tidak catat data sensitif | Aplikasi | 🔴 Wajib |
| 8 | `composer audit` di CI/CD pipeline | CI/CD | 🔴 Wajib |
| 9 | `.env` tidak di-commit, placeholder kosong | Ops | 🔴 Wajib |
| 10 | Rate limiting export + WA (bukan hanya login) | Aplikasi | 🟡 Penting |
| 11 | Backup harian ke R2 via spatie/laravel-backup | Ops | 🔴 Wajib |
| 12 | R2 token terpisah (write-only di server, read-only offline) | Ops | 🔴 Wajib |
| 13 | SOP operator IT RS + rekomendasi UPS, RAID, patch | Ops | 🟡 Penting |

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
