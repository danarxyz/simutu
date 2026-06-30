# Operational Documentation — SIMUTU
**Rumah Sakit Prima Medika**
Versi: 2.0 | Tanggal: 2026-03-26

---

## 1. Caching Strategy

Redis digunakan sebagai cache layer untuk mengurangi query PostgreSQL yang berat dan berulang.

### Apa yang di-cache

| Data | Cache Key Pattern | TTL | Invalidasi |
|------|------------------|-----|------------|
| Capaian per mapping per bulan | `capaian:{mappingId}:{tahun}:{bulan}` | 15 menit | DailyInputObserver → DailyInputChanged → InvalidateLaporanCacheListener |
| Agregat capaian per unit | `capaian:unit:{unitId}:{tahun}:{bulan}` | 15 menit | Sama dengan atas |
| Agregat capaian RS | `capaian:rs:{bookId}:{tahun}:{bulan}` | 15 menit | Sama dengan atas |
| Progress monitoring harian | `monitoring:progress:{unitId}:{tahun}:{bulan}` | 15 menit | Sama dengan atas |
| Daftar indikator aktif | `indicators:active` | 24 jam | Saat ada perubahan kamus |
| Daftar unit aktif | `units:active` | 24 jam | Saat ada perubahan unit |

### Yang TIDAK di-cache
- Data input form (selalu fresh dari DB)
- Audit log (selalu real-time)
- Session user (dihandle Laravel session driver Redis)

### Cache Invalidation
Gunakan **event-based invalidation** via Eloquent Observer — tidak boleh tersebar di controller/service. Lihat ADR-008 prinsip 4.

---

## 2. Queue & Background Job

Menggunakan **Laravel Horizon** dengan Redis sebagai queue driver.

**Prinsip:** Queue hanya untuk operasi berat, external API, atau background task. Lihat ADR-002.

### Queue Configuration

| Queue | Prioritas | Fungsi | Timeout | Retry |
|-------|-----------|--------|---------|-------|
| `high` | Tertinggi | Kirim WA manual (Admin trigger) | 60 detik | 3x |
| `default` | Normal | Kirim WA otomatis (Scheduler trigger) | 60 detik | 3x |
| `low` | Rendah | Export PDF/Excel, audit log | 120 detik | 1x |

### Retry & Failed Job

- **Retry:** 3x untuk job WA, 1x untuk export
- **Backoff:** 60 detik antar retry
- **Failed job:** tersimpan di tabel `failed_jobs` → Admin bisa re-dispatch dari Horizon dashboard
- **Notifikasi:** Email ke Admin jika ada failed job

### Queue Worker Crash Recovery

Container `horizon` dikonfigurasi dengan `restart: unless-stopped` — otomatis restart jika crash. Horizon sendiri punya supervisor bawaan yang restart worker jika ada yang mati.

### Mitigasi Redis Down — Setup External Monitor

`Worker::$stopOnLostConnection = false` (aktif di production) berarti jika Redis mati, Horizon **tidak crash** — worker tetap hidup tapi diam, tidak proses apapun. Docker tidak akan restart Horizon karena prosesnya masih jalan. **Tidak ada alert otomatis dari dalam sistem.**

**Wajib pasang external monitor sebelum production:**

1. Daftar [Uptime Robot](https://uptimerobot.com) (free tier: 50 monitors, interval 5 menit)
2. Buat monitor tipe **HTTP(s)** ke `https://<domain>/health`
3. Keyword: `"redis":"ok"` — trigger alert jika keyword tidak ditemukan
4. Set alert ke WA/email admin

Endpoint `/health` return:
```json
{"redis":"ok","db":"ok"}   → HTTP 200
{"redis":"fail","db":"ok"} → HTTP 503
```

### Recovery Runbook — Redis Down

**Gejala:** Export stuck "sedang diproses" | WA notif tidak terkirim | `/health` return 503

#### Skenario A: Redis restart singkat (detik — OOM, container restart)
```bash
# Docker restart otomatis via restart: unless-stopped
# Worker reconnect otomatis via stopOnLostConnection = false
# Tidak perlu action manual — tunggu /health kembali 200
docker compose logs redis --tail=50   # verifikasi Redis kembali normal
```

#### Skenario B: Redis mati lama (disk penuh, data corrupt)
```bash
# 1. Diagnosa
docker compose ps                          # cek status semua container
docker compose logs redis --tail=100       # lihat error Redis

# 2. Fix Redis
docker compose restart redis               # coba restart dulu
# Jika gagal:
docker compose down redis && docker compose up -d redis

# 3. Verifikasi Redis hidup
docker compose exec redis redis-cli ping   # harus return PONG

# 4. Restart Horizon agar reconnect bersih
docker compose restart horizon

# 5. Cek worker jalan
# Buka /horizon di browser — status harus "Active"
```

#### Recovery Data Setelah Redis Restart

| Data | Status | Action |
|------|--------|--------|
| Cache laporan | **Hilang** (Redis flush) | Otomatis rebuild saat request berikutnya — lambat sekali, normal |
| Session user | **Hilang** (Redis flush) | User logout otomatis, harus login ulang |
| Queue jobs pending | **Hilang jika Redis data hilang** | Cek tabel di bawah |
| Failed jobs | **Aman** (di PostgreSQL) | Re-dispatch dari `/horizon` → Failed Jobs |

**Recovery queue jobs yang hilang:**
```bash
# Export stuck di status 'processing' → CleanupExpiredExportsJob handle otomatis jam 02:00
# Atau paksa sekarang:
docker compose exec app php artisan app:cleanup-expired-exports

# WA log yang pending tapi belum dikirim → cek tabel wa_send_logs
docker compose exec app php artisan tinker
>>> App\Models\WaSendLog::where('status', 'pending')->count()
# Jika ada → re-dispatch manual atau tunggu trigger WA berikutnya
```

#### Skenario C: Horizon zombie (proses hidup, tidak proses job)
Terjadi jika Redis sudah kembali tapi Horizon tidak reconnect:
```bash
docker compose restart horizon
# Cek /horizon — tunggu status "Active"
```

---

## 3. Scheduled Tasks

Menggunakan **Laravel Scheduler** di container `scheduler` terpisah.

| Task | Schedule | Fungsi |
|------|----------|--------|
| Auto-lock periode | Setiap hari 00:05 WIB | Kunci `submission_periods` yang sudah H+N (N dari tabel `settings`) |
| Buat submission_periods | Setiap tanggal 1 pukul 00:01 WIB | Buat row periode baru untuk semua unit aktif |
| Reminder WA otomatis | Setiap hari 08:00 WIB | Cek unit belum isi di H+5, push job ke queue |
| Backup database | Setiap hari 02:00 WIB | `backup:run --only-db` → upload ke R2 |
| Cleanup backup lama | Setiap hari 01:00 WIB | `backup:clean` → hapus backup > 30 hari |
| Monitor backup | Setiap hari 03:00 WIB | `backup:monitor` → notif email jika backup gagal |

**Timezone:** `Asia/Jakarta` (WIB, UTC+7) — set di `config/app.php`

**Jika scheduler container mati** → tasks tidak berjalan. Docker restart policy `unless-stopped` memitigasi ini — container restart otomatis jika crash.

---

## 4. Docker — Konfigurasi Production

### Restart Policy

Semua container production wajib pakai `restart: unless-stopped` — container otomatis nyala kembali jika server RS direstart atau container crash.

```yaml
# docker-compose.prod.yml
services:
  app:
    restart: unless-stopped

  webserver:
    restart: unless-stopped

  db:
    restart: unless-stopped
    volumes:
      - postgres_data:/var/lib/postgresql/data  # data persist

  redis:
    restart: unless-stopped
    volumes:
      - redis_data:/data  # data persist

  horizon:
    restart: unless-stopped

  scheduler:
    restart: unless-stopped

  gotenberg:
    restart: unless-stopped

volumes:
  postgres_data:
  redis_data:
```

**Kenapa `unless-stopped` bukan `always`:** `always` akan restart container bahkan setelah sengaja di-stop (`docker compose stop`). `unless-stopped` menghormati stop manual — lebih aman untuk maintenance.

### Health Checks

```yaml
services:
  app:
    healthcheck:
      test: ["CMD", "php-fpm", "-t"]
      interval: 30s
      timeout: 10s
      retries: 3

  db:
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U simutu"]
      interval: 10s
      timeout: 5s
      retries: 5

  redis:
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 10s
      timeout: 5s
      retries: 3

  webserver:
    depends_on:
      app:
        condition: service_healthy
```

Health check memastikan container benar-benar siap sebelum traffic masuk — bukan hanya "jalan" tapi tidak merespons.

---

## 5. Log Management

### Log Channel per Environment

| Environment | Channel | Level | Output |
|-------------|---------|-------|--------|
| Local | `daily` | `debug` | `storage/logs/laravel-YYYY-MM-DD.log` |
| Staging | `daily` | `info` | `storage/logs/laravel-YYYY-MM-DD.log` |
| Production | `daily` | `error` | `storage/logs/laravel-YYYY-MM-DD.log` |

### Log Rotation

Laravel channel `daily` otomatis buat file log baru setiap hari. Konfigurasi retensi:

```php
// config/logging.php
'daily' => [
    'driver' => 'daily',
    'path' => storage_path('logs/laravel.log'),
    'level' => env('LOG_LEVEL', 'error'),
    'days' => 30,  // simpan 30 hari, hapus yang lebih lama
],
```

**Peringatan disk:** Log 30 hari + backup harian bisa mengisi disk. Monitor disk usage — alert jika > 80%.

### Error Handling Policy

| Tipe Error | Handling |
|------------|---------|
| Validation error | Return ke form dengan pesan user-friendly |
| 404 Not Found | Halaman 404 custom |
| 403 Forbidden | Halaman 403 custom |
| 500 Server Error | Halaman error generic — tanpa technical detail |
| Queue job failed | Catat di `failed_jobs`, notif email ke Admin |
| Fonnte API failed | Retry 3x, catat di audit log jika tetap gagal |

---

## 6. Error Monitoring Production — Laravel Pulse

**Keputusan:** Pakai **Laravel Pulse** sebagai pengganti Telescope di production.

**Alasan:** Telescope menyimpan semua request/response (termasuk data sensitif) — tidak aman di production. Laravel Pulse hanya monitor metrics agregat: query lambat, error rate, queue health, server stats. Self-hosted, tidak perlu akun eksternal.

**Install:**
```bash
composer require laravel/pulse
php artisan vendor:publish --provider="Laravel\Pulse\PulseServiceProvider"
php artisan migrate
```

**Akses dashboard:** `/pulse` — hanya bisa diakses user dengan role Admin.

```php
// config/pulse.php — batasi akses ke Admin saja
'middleware' => ['web', 'auth', \App\Http\Middleware\AdminOnly::class],
```

**Yang dimonitor Pulse:**

| Metric | Kegunaan |
|--------|---------|
| Slow queries | Deteksi query yang perlu dioptimasi |
| Error rate | Alert jika error meningkat tiba-tiba |
| Queue health | Pastikan Horizon worker tidak stuck |
| Cache hit rate | Pastikan Redis cache berfungsi |
| Server CPU/RAM | Pantau resource usage server RS |

**Perbedaan dengan Telescope:**

| | Telescope | Pulse |
|--|-----------|-------|
| Environment | Dev/Staging only | Semua incl. Production |
| Data yang disimpan | Semua request detail | Agregat metrics saja |
| Risiko data sensitif | Tinggi | Rendah |
| Storage | Database | Database (ringan) |

---

## 7. Uptime Monitoring

**Keputusan:** Pakai **UptimeRobot** (free tier) untuk monitor ketersediaan SIMUTU dari luar server.

**Alasan:** Laravel Pulse hanya bisa diakses jika aplikasi masih jalan. Jika server down total, Pulse tidak bisa diakses. UptimeRobot ping dari luar → alert jika tidak ada respons.

**Setup:**
- Daftar di uptimerobot.com
- Monitor URL: `https://simutu.rsprimamedika.com/health`
- Interval check: 5 menit
- Alert via email ke: Admin SIMUTU + IT RS

**Health endpoint:**
```php
// routes/web.php
Route::get('/health', fn() => response()->json(['status' => 'ok']))->name('health');
```

**Alert:** Email otomatis jika SIMUTU tidak merespons dalam 5 menit.

---

## 8. Backup Strategy

Lihat ADR-010 section 11 untuk detail lengkap. Ringkasan:

- **Tool:** `spatie/laravel-backup`
- **Jadwal:** Harian pukul 02:00 WIB
- **Destination:** Cloudflare R2 (private bucket)
- **Retensi:** 30 hari harian, 8 minggu mingguan, 4 bulan bulanan
- **Notifikasi:** Email ke Admin jika backup gagal

### R2 API Token — Dual Credential

| Token | Permission | Lokasi Penyimpanan |
|-------|-----------|-------------------|
| `R2_BACKUP_KEY` | Write + List only | `.env` di server production |
| `R2_RESTORE_KEY` | Read + List only | **Offline** — USB / dokumen fisik di RS |

Token restore **tidak ada di server** — proteksi dari ransomware yang kompromi server.

### Pre-deploy Backup

Setiap sebelum deploy ke production, jalankan backup manual:
```bash
docker compose exec app php artisan backup:run --only-db
```

---

## 9. Environment Configuration

### `.env` Production — Semua Variable

```env
# ─── App ───────────────────────────────────────
APP_NAME=SIMUTU
APP_ENV=production
APP_KEY=                          # generate: php artisan key:generate — JANGAN GANTI setelah prod
APP_DEBUG=false                   # WAJIB false di production
APP_URL=https://simutu.rsprimamedika.com
APP_TIMEZONE=Asia/Jakarta
LOG_LEVEL=error

# ─── Database ──────────────────────────────────
DB_CONNECTION=pgsql
DB_HOST=db                        # nama service Docker, bukan localhost
DB_PORT=5432
DB_DATABASE=simutu
DB_USERNAME=simutu
DB_PASSWORD=                      # isi di server, jangan commit

# ─── Redis ─────────────────────────────────────
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=                   # set password Redis di production

# ─── Cache & Session ───────────────────────────
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true        # WAJIB true di production (HTTPS)

# ─── Queue ─────────────────────────────────────
QUEUE_CONNECTION=redis

# ─── Mail (SMTP server RS Prima Medika) ────────
MAIL_MAILER=smtp
MAIL_HOST=                        # koordinasi dengan IT RS untuk SMTP server internal
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@rsprimamedika.com
MAIL_FROM_NAME=SIMUTU

# ─── WhatsApp (Fonnte) ─────────────────────────
FONNTE_API_KEY=                   # RAHASIA — jangan commit ke git
FONNTE_API_URL=https://api.fonnte.com/send

# ─── File Storage (Cloudflare R2) ──────────────
FILESYSTEM_DISK=r2
CLOUDFLARE_R2_ACCESS_KEY_ID=      # write-only token (untuk backup & export upload)
CLOUDFLARE_R2_SECRET_ACCESS_KEY=  # write-only secret
CLOUDFLARE_R2_BUCKET=simutu-prod
CLOUDFLARE_R2_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
CLOUDFLARE_R2_REGION=auto

# ─── Backup ────────────────────────────────────
BACKUP_NOTIFICATION_EMAIL=        # email admin yang terima notif jika backup gagal

# ─── Security ──────────────────────────────────
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_MINUTES=10
```

### APP_KEY — Aturan Kritis

```
⚠️ APP_KEY TIDAK BOLEH BERUBAH setelah production berjalan.
```

APP_KEY dipakai untuk enkripsi session, cookie, dan data terenkripsi. Jika berubah:
- Semua session aktif invalid → semua user ter-logout
- Data yang dienkripsi dengan key lama tidak bisa dibaca
- Potensi kehilangan data jika ada field encrypted di DB

**Prosedur:** Generate sekali saat setup awal → simpan di tempat aman → jangan pernah regenerate di production.

### Perbedaan per Environment

| Variable | Local | Staging | Production |
|----------|-------|---------|------------|
| `APP_ENV` | `local` | `staging` | `production` |
| `APP_DEBUG` | `true` | `false` | `false` |
| `LOG_LEVEL` | `debug` | `info` | `error` |
| `MAIL_MAILER` | `log` | `smtp` | `smtp` |
| `SESSION_SECURE_COOKIE` | `false` | `true` | `true` |
| `FILESYSTEM_DISK` | `local` | `r2` | `r2` |

---

## 10. Deployment Runbook

### Pre-deploy Checklist
- [ ] Backup database production: `php artisan backup:run --only-db`
- [ ] Test di staging sudah pass semua
- [ ] Migration sudah di-test di staging
- [ ] `.env` production sudah diupdate jika ada variable baru

### Deploy ke Staging (otomatis via GitLab CI)
```
Push ke branch develop → GitLab CI → auto deploy staging
```

### Deploy ke Production (manual approval)
```
Merge develop → main → GitLab CI → manual approval → deploy production
```

### Post-deploy Verification
- [ ] Halaman login muncul
- [ ] Login sebagai Admin, cek dashboard
- [ ] Cek `/horizon` — worker running
- [ ] Cek `/pulse` — metrics normal
- [ ] Test input data + lihat laporan
- [ ] Cek UptimeRobot — status hijau

### Rollback
```bash
# Rollback ke image sebelumnya
docker compose pull [previous-image-tag]
docker compose up -d

# Rollback migration jika diperlukan
docker compose exec app php artisan migrate:rollback
```

---

## 11. Maintenance Window

- **Jadwal:** Setiap Minggu pukul 02:00–04:00 WIB (jika diperlukan, tidak rutin)
- **Notifikasi:** Informasikan ke Admin RS minimal H-1
- **Graceful shutdown:** pastikan tidak ada job queue yang sedang berjalan sebelum stop

```bash
# Sebelum maintenance
docker compose exec app php artisan horizon:terminate  # tunggu job selesai
docker compose stop

# Setelah maintenance
docker compose up -d
```

---

## 12. Handover ke IT RS Prima Medika

### Yang Harus Diserahkan saat Go-Live

| Item | Format |
|------|--------|
| Source code + akses GitLab | Akses ke repo GitLab |
| `.env` production | Diserahkan langsung (bukan via Git) |
| R2 restore token (read-only) | USB / dokumen fisik — disimpan aman oleh IT RS |
| APP_KEY | Diserahkan langsung, simpan aman |
| Akun Cloudflare R2 | Transfer ownership atau buat akun atas nama RS |
| Akun Fonnte API | Transfer ownership ke RS |
| Akses GitLab CI/CD | Tambahkan IT RS sebagai maintainer |

### Training yang Diperlukan

| Audiens | Materi |
|---------|--------|
| Admin / Komite Mutu | Cara pakai semua fitur admin: kamus, buku, mapping, monitoring, laporan |
| Staf Unit | Cara input data harian, lihat dashboard unit, download laporan |
| IT RS | SOP operasional: start/stop sistem, cek backup, cek log, basic troubleshooting |

### SOP Operasional untuk IT RS

**Start sistem:**
```bash
cd /path/to/simutu
docker compose -f docker-compose.prod.yml up -d
```

**Stop sistem (maintenance):**
```bash
docker compose -f docker-compose.prod.yml stop
```

**Restart satu service:**
```bash
docker compose -f docker-compose.prod.yml restart app
```

**Cek status semua container:**
```bash
docker compose -f docker-compose.prod.yml ps
```

**Cek log aplikasi:**
```bash
docker compose -f docker-compose.prod.yml exec app tail -f storage/logs/laravel-$(date +%Y-%m-%d).log
```

**Cek log container:**
```bash
docker compose -f docker-compose.prod.yml logs --tail=50 app
```

**Verifikasi backup berjalan:**
- Buka Cloudflare R2 dashboard → bucket `simutu-prod` → folder `simutu/`
- Pastikan ada file backup hari ini (dibuat pukul 02:00 WIB)

### Support Period

Setelah go-live, rekomendasikan **3 bulan support** dari developer untuk:
- Bug fix critical
- Pendampingan IT RS
- Penyesuaian konfigurasi

Setelah 3 bulan → IT RS handle mandiri dengan panduan dokumentasi ini.

