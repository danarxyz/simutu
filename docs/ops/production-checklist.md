# Production Readiness Checklist — SIMUTU
**Rumah Sakit Prima Medika**
Versi: 1.0 | Tanggal: 2026-05-08

Checklist ini mencakup semua layer dari browser user hingga server.
Setiap item harus ✅ sebelum go-live.

---

## Layer 1 — DNS & Domain

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 1.1 | Domain `simutu.rsprimamedika.com` pointing ke IP server RS | `nslookup simutu.rsprimamedika.com` | ⏳ |
| 1.2 | `APP_URL=https://simutu.rsprimamedika.com` di `.env` production | `grep APP_URL .env` | ⏳ |
| 1.3 | TTL DNS sudah propagasi (< 5 menit untuk cutover cepat) | `dig simutu.rsprimamedika.com` | ⏳ |

---

## Layer 2 — TLS / HTTPS (Nginx)

> **Perlu perubahan kode** — `docker/nginx/default.conf`

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 2.1 | Nginx listen port 443 + SSL certificate terpasang | `curl -I https://simutu.rsprimamedika.com` | ❌ Belum di nginx conf |
| 2.2 | HTTP (port 80) redirect ke HTTPS otomatis | `curl -I http://simutu.rsprimamedika.com` → 301 | ❌ Belum di nginx conf |
| 2.3 | SSL certificate valid (Let's Encrypt atau sertifikat RS) | `openssl s_client -connect simutu.rsprimamedika.com:443` | ⏳ |
| 2.4 | TLS 1.2+ only — TLS 1.0/1.1 disabled | `nmap --script ssl-enum-ciphers` | ⏳ |
| 2.5 | HSTS header di response: `Strict-Transport-Security: max-age=31536000` | `curl -I https://...` | ❌ Belum (bagian security headers) |

**Perubahan yang diperlukan di `docker/nginx/default.conf`:**
```nginx
# Redirect HTTP ke HTTPS
server {
    listen 80;
    server_name simutu.rsprimamedika.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name simutu.rsprimamedika.com;

    ssl_certificate /etc/ssl/certs/simutu.crt;
    ssl_certificate_key /etc/ssl/private/simutu.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;

    server_tokens off;
    # ... (lanjut ke security headers)
}
```

---

## Layer 3 — Nginx Web Server

> **Perlu perubahan kode** — `docker/nginx/default.conf`

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 3.1 | `server_tokens off` — Nginx version tidak di-expose | `curl -I https://...` → tidak ada `Server: nginx/x.x.x` | ❌ Missing |
| 3.2 | `X-Frame-Options: SAMEORIGIN` | `curl -I https://...` | ❌ Missing |
| 3.3 | `X-Content-Type-Options: nosniff` | `curl -I https://...` | ❌ Missing |
| 3.4 | `X-XSS-Protection: 1; mode=block` | `curl -I https://...` | ❌ Missing |
| 3.5 | `Referrer-Policy: strict-origin-when-cross-origin` | `curl -I https://...` | ❌ Missing |
| 3.6 | `Permissions-Policy: geolocation=(), microphone=(), camera=()` | `curl -I https://...` | ❌ Missing |
| 3.7 | `Content-Security-Policy` header | `curl -I https://...` | ❌ Missing |
| 3.8 | `Strict-Transport-Security` header | `curl -I https://...` | ❌ Missing |
| 3.9 | `fastcgi_read_timeout 120` sudah ada | `cat docker/nginx/default.conf` | ✅ Ada |
| 3.10 | `location ~ /\.ht { deny all; }` — dot files blocked | `curl https://.../. env` → 403 | ✅ Ada |
| 3.11 | `gzip_static on` sudah ada | `cat docker/nginx/default.conf` | ✅ Ada |

**Perubahan yang diperlukan — tambahkan ke server block:**
```nginx
server_tokens off;

add_header X-Frame-Options "SAMEORIGIN" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-XSS-Protection "1; mode=block" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:;" always;
```

---

## Layer 4 — Docker & Infrastruktur

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 4.1 | Semua container `restart: unless-stopped` | `grep restart docker-compose.yml` | ✅ Sudah |
| 4.2 | Health check ada di `db` dan `redis` container | `grep healthcheck docker-compose.yml` | ✅ Sudah |
| 4.3 | `postgres_data` volume di-mount — data tidak hilang saat container restart | `docker volume inspect simutu_postgres_data` | ✅ Sudah |
| 4.4 | `redis_data` volume di-mount | `docker volume inspect simutu_redis_data` | ✅ Sudah |
| 4.5 | PHP-FPM container berjalan sebagai non-root user | `docker compose exec app whoami` → bukan `root` | ⏳ Belum diverifikasi |
| 4.6 | `POSTGRES_PASSWORD` di-set via env var (bukan hardcoded) | Sudah pakai `${POSTGRES_PASSWORD}` | ✅ Sudah |
| 4.7 | `APP_ENV=production` di-set di server (bukan default `local`) | `docker compose exec app php artisan env` | ⚠️ Default `local` jika tidak di-set |
| 4.8 | `.env` production tidak di-commit ke Git | `git log -- .env` → tidak ada | ✅ `.gitignore` |
| 4.9 | Port database (5432) tidak expose ke luar Docker network | `docker-compose.yml` — tidak ada `ports: 5432:5432` | ⏳ Cek |
| 4.10 | Port Redis (6379) tidak expose ke luar Docker network | `docker-compose.yml` — tidak ada `ports: 6379:6379` | ⏳ Cek |

---

## Layer 5 — Environment & Secrets

| # | Item | Nilai Production | Status |
|---|------|-----------------|--------|
| 5.1 | `APP_DEBUG=false` | Wajib `false` | ❌ Saat ini `true` di dev |
| 5.2 | `APP_ENV=production` | Wajib `production` | ⚠️ Set saat deploy |
| 5.3 | `APP_KEY` di-generate dan tidak pernah diganti | `php artisan key:generate` sekali saja | ⏳ |
| 5.4 | `LOG_LEVEL=error` | Jangan `debug` di prod | ⚠️ Set saat deploy |
| 5.5 | `LOG_STACK=daily` | Bukan `single` — supaya rotate | ❌ Saat ini `single` |
| 5.6 | `SESSION_DRIVER=redis` | Lebih performa dari `database` | ⚠️ Saat ini `database` |
| 5.7 | `SESSION_SECURE_COOKIE=true` | Cookie hanya via HTTPS | ✅ Sudah di `.env` |
| 5.8 | `SESSION_LIFETIME=120` | 2 jam sesuai ADR-010 | ✅ Sudah |
| 5.9 | `REDIS_PASSWORD` di-set (bukan `null`) | String acak kuat | ❌ Saat ini `null` |
| 5.10 | `POSTGRES_PASSWORD` kuat (min 24 char, random) | Generate: `openssl rand -base64 32` | ⏳ |
| 5.11 | `FONNTE_API_KEY` di-isi | Koordinasi dengan RS | ⏳ |
| 5.12 | `MAIL_*` dikonfigurasi (SMTP RS) | Test kirim email | ⏳ |
| 5.13 | `BACKUP_NOTIFICATION_EMAIL` di-set | Email IT RS | ⏳ |
| 5.14 | `CLOUDFLARE_R2_ACCESS_KEY_ID` + `SECRET` di-set (write-only token) | Test `backup:run` | ❌ Belum ada creds |
| 5.15 | `CLOUDFLARE_R2_BUCKET` + `ENDPOINT` di-set | | ❌ Belum ada creds |
| 5.16 | `SESSION_SAME_SITE=lax` | Default sudah lax | ✅ Default |

---

## Layer 6 — Laravel Application

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 6.1 | `php artisan migrate --force` berhasil di production | Exit code 0 | ⏳ |
| 6.2 | `php artisan config:cache` berjalan | Tidak ada error | ⏳ |
| 6.3 | `php artisan route:cache` berjalan | Tidak ada error | ⏳ |
| 6.4 | `php artisan view:cache` berjalan | Tidak ada error | ⏳ |
| 6.5 | `php artisan storage:link` berjalan | `public/storage` symlink ada | ⏳ |
| 6.6 | `composer audit` tidak ada vulnerability kritis | Exit code 0 | ⏳ |
| 6.7 | `storage/` dan `bootstrap/cache/` writable | `php artisan about` tidak ada error permissions | ⏳ |
| 6.8 | `APP_URL` pakai `https://` — URL signed / temporary URL benar | Test download export | ⏳ |

---

## Layer 7 — Autentikasi & Session

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 7.1 | Login rate limit aktif: 5x gagal → lock 10 menit | Test login salah 5x berturut | ✅ Sudah (ADR-017) |
| 7.2 | Auth event logging aktif: login/logout/failed + IP | Login → cek `activity_log` | ✅ `LogAuthEvent` terdaftar |
| 7.3 | Password hashing Argon2id | `config/hashing.php` driver = `argon2id` | ✅ Sudah |
| 7.4 | Session timeout 2 jam | Login → idle 2 jam → session expired | ✅ `SESSION_LIFETIME=120` |
| 7.5 | Cookie `HttpOnly=true` | DevTools → Application → Cookies | ✅ Default true |
| 7.6 | Cookie `Secure=true` di production | DevTools (hanya berlaku di HTTPS) | ✅ `SESSION_SECURE_COOKIE=true` |
| 7.7 | Cookie `SameSite=Lax` | DevTools | ✅ Default lax |
| 7.8 | Post-login redirect sesuai role (admin→`/admin`, operator→`/unit`) | Test login tiap role | ✅ Sudah |
| 7.9 | User non-aktif tidak bisa login | Set `is_active=false` → coba login | ✅ Sudah |

---

## Layer 8 — Otorisasi & RBAC

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 8.1 | `admin` bisa akses semua fitur admin panel | Login admin → cek semua menu | ✅ |
| 8.2 | `direktur` hanya view-only di admin panel — tidak bisa create/edit/delete | Login direktur → semua tombol form hilang | ✅ `DirekturReadonly` trait |
| 8.3 | `direktur` tidak bisa akses MonitoringPengisian | Login direktur → buka `/admin/monitoring-pengisian` → redirect | ✅ `canAccess()` admin-only |
| 8.4 | `unit_operator` tidak bisa akses admin panel | Login operator → buka `/admin` → redirect | ✅ |
| 8.5 | `unit_operator` tidak bisa input data unit lain | Forge `mapping_id` unit lain → 403 | ✅ `StoreDailyInputRequest::authorize()` |
| 8.6 | `unit_manager` tidak bisa input data unit lain | Sama | ✅ |
| 8.7 | Export download auth check — user lain tidak bisa download file orang lain | Akses `/exports/{id}/download` milik user lain → 403 | ✅ Ownership check |
| 8.8 | `UnitScope` aktif di semua model unit panel | Query dari unit A tidak return data unit B | ✅ `MappingUnitScope` di AtlRecord + DailyInput |

---

## Layer 9 — Database (PostgreSQL)

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 9.1 | `N > D` diblokir di DB level (CHECK constraint) | `INSERT` langsung via psql → constraint error | ✅ Sudah |
| 9.2 | Unique constraint `(book_id, indicator_id)` di `book_indicators` | Insert duplikat → error | ✅ Sudah |
| 9.3 | DB password kuat, tidak default | `grep POSTGRES_PASSWORD .env` | ⏳ |
| 9.4 | DB port tidak expose ke luar container network | `nmap -p 5432 <server-ip>` → filtered | ⏳ |
| 9.5 | Index `submission_periods(unit_id, period_month, period_year)` ada | `\d submission_periods` via psql | ✅ Migration ada |
| 9.6 | Index `indicator_unit_mappings(unit_id)` ada | `\d indicator_unit_mappings` via psql | ✅ Migration ada |
| 9.7 | `php artisan migrate` tidak ada pending migration | `php artisan migrate:status` → semua `Ran` | ⏳ |
| 9.8 | MVCC + `REPEATABLE READ` aktif untuk export job | Code review `ExportLaporanExcelJob` | ✅ Sudah |

---

## Layer 10 — Cache & Queue (Redis + Horizon)

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 10.1 | Redis password di-set (`--requirepass`) | `redis-cli -a <password> ping` | ❌ Saat ini tanpa password |
| 10.2 | `REDIS_PASSWORD` di `.env` sesuai | Laravel bisa connect Redis | ❌ Saat ini `null` |
| 10.3 | Horizon running | `/horizon` → status `active` | ✅ Container ada |
| 10.4 | `horizon:snapshot` terjadwal setiap 5 menit | Cek console.php | ✅ Sudah |
| 10.5 | Queue `high`, `default`, `low` semua ada di Horizon config | `/horizon` → queues tab | ⏳ |
| 10.6 | Failed jobs tabel ada | `php artisan migrate:status` | ✅ Laravel default |
| 10.7 | Cache invalidation berjalan — edit DailyInput → cache clear | Input data → cek `capaian:*` key hilang | ✅ Observer pattern |

---

## Layer 11 — File Storage & Export (Cloudflare R2)

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 11.1 | R2 bucket dibuat (private, bukan public) | Cloudflare dashboard | ❌ Belum setup |
| 11.2 | API token write-only (`R2_BACKUP_KEY`) — hanya PUT + LIST, tidak bisa DELETE | Test: coba DELETE via API token ini → 403 | ❌ Belum setup |
| 11.3 | API token read-only (`R2_RESTORE_KEY`) disimpan offline (USB/dokumen fisik) | Verifikasi fisik dengan IT RS | ❌ Belum setup |
| 11.4 | Download export via signed URL + auth (bukan public URL) | Test download → perlu login | ✅ Sudah (ownership check + local storage saat ini) |
| 11.5 | `FILESYSTEM_DISK=r2` di `.env` production | Bukan `local` | ⏳ Set saat deploy |
| 11.6 | Test upload export ke R2 berhasil | Export laporan → cek file muncul di R2 bucket | ⏳ |

---

## Layer 12 — Backup & Disaster Recovery

> **`spatie/laravel-backup` belum diinstall** — ini blocking go-live.

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 12.1 | `composer require spatie/laravel-backup` | `composer show spatie/laravel-backup` | ❌ Belum install |
| 12.2 | `config/backup.php` dikonfigurasi (bucket R2, retensi, email notif) | `php artisan vendor:publish --provider="..."` | ❌ Config tidak ada |
| 12.3 | `backup:run`, `backup:clean`, `backup:monitor` terjadwal di console.php | `grep backup routes/console.php` | ❌ Belum terjadwal |
| 12.4 | `backup:run --only-db` berhasil upload ke R2 | Cek bucket R2 setelah jalankan command | ❌ Belum ada R2 creds |
| 12.5 | Email notifikasi dikirim jika backup gagal | Test: matikan R2 sementara → cek email | ⏳ |
| 12.6 | Restore dari backup berhasil | Test restore ke container DB baru | ⏳ |
| 12.7 | Pre-deploy backup dijalankan manual sebelum setiap deploy | SOP: `php artisan backup:run --only-db` | ⏳ Jadikan kebiasaan |
| 12.8 | Retensi backup: 7 hari semua, 30 hari daily, 8 minggu weekly, 4 bulan monthly | `config/backup.php` | ⏳ |

**Yang perlu dilakukan:**
```bash
composer require spatie/laravel-backup
php artisan vendor:publish --provider="Spatie\Backup\BackupServiceProvider"
# Konfigurasi config/backup.php (sesuai ADR-010 section 11)
# Tambahkan schedule di routes/console.php:
# Schedule::command('backup:run --only-db')->dailyAt('02:00');
# Schedule::command('backup:clean')->dailyAt('01:00');
# Schedule::command('backup:monitor')->dailyAt('03:00');
```

---

## Layer 13 — Monitoring & Alerting

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 13.1 | UptimeRobot monitor aktif untuk `https://simutu.rsprimamedika.com/health` | Dashboard UptimeRobot → status hijau | ⏳ Belum setup |
| 13.2 | Alert email ke IT RS jika down > 5 menit | Matikan server sementara → cek email | ⏳ |
| 13.3 | Laravel Pulse bisa diakses di `/pulse` (admin only) | Login admin → `/pulse` | ⏳ Cek akses |
| 13.4 | Horizon dashboard di `/horizon` (admin only) | Login admin → `/horizon` → active | ✅ |
| 13.5 | Disk usage monitoring — alert jika > 80% | Setup di server (cron + email) atau UptimeRobot disk check | ⏳ |
| 13.6 | Email notifikasi failed job aktif | Dispatch job yang pasti gagal → cek email | ⏳ |

---

## Layer 14 — Audit & Compliance (KARS)

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 14.1 | Login/logout/failed login tercatat di `activity_log` | Login → cek tabel | ✅ `LogAuthEvent` |
| 14.2 | IP address tercatat di audit log login | Cek `activity_log.properties` | ✅ `LogAuthEvent` mencatat IP |
| 14.3 | Perubahan data DailyInput tercatat | Edit input → cek `activity_log` | ✅ Observer |
| 14.4 | Password hash TIDAK masuk `activity_log` | Reset password → cek `activity_log` | ✅ `logOnly([...])` tanpa password |
| 14.5 | `activitylog:clean --days=365` terjadwal monthly | `grep activitylog routes/console.php` | ✅ Sudah |
| 14.6 | Export TTD (tanda tangan) flow berjalan | Test sign export oleh dua pihak | ⏳ |

---

## Layer 15 — Seeder & Data Awal

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 15.1 | Role & permission di-seed (`admin`, `direktur`, `unit_operator`, `unit_manager`) | `php artisan db:seed` → cek tabel `roles` | ⏳ |
| 15.2 | User admin pertama dibuat | `php artisan db:seed --class=AdminUserSeeder` atau manual | ⏳ |
| 15.3 | Settings default ada (`grace_period_days`, `admin_wa_number`) | Cek tabel `settings` | ⏳ |
| 15.4 | Data kamus indikator awal di-import | Admin panel → Kamus Indikator → tidak kosong | ⏳ |

---

## Checklist Pre-Deploy (Setiap Deploy ke Production)

```bash
# 1. Backup dulu
docker compose exec app php artisan backup:run --only-db

# 2. Test di staging sudah pass
# 3. Pull image terbaru
docker compose pull

# 4. Jalankan migration
docker compose exec app php artisan migrate --force

# 5. Clear & rebuild cache
docker compose exec app php artisan optimize

# 6. Restart containers
docker compose up -d

# 7. Verifikasi
curl -f https://simutu.rsprimamedika.com/health
```

## Checklist Post-Deploy

- [ ] Halaman login muncul
- [ ] Login sebagai Admin — dashboard terbuka
- [ ] `/horizon` → status `active`
- [ ] `/pulse` → metrics normal
- [ ] Test input data satu indikator
- [ ] Test export laporan unit
- [ ] UptimeRobot — status hijau
- [ ] Cek R2 bucket — backup hari ini ada

---

## Summary Status

| Layer | Items | ✅ Siap | ❌ Perlu Kerja |
|-------|-------|---------|---------------|
| DNS & Domain | 3 | 0 | 3 |
| TLS / HTTPS | 5 | 0 | 5 |
| Nginx Web Server | 11 | 3 | 8 |
| Docker & Infra | 10 | 5 | 5 |
| Environment & Secrets | 16 | 4 | 12 |
| Laravel App | 8 | 0 | 8 |
| Autentikasi | 9 | 8 | 1 |
| Otorisasi RBAC | 8 | 8 | 0 |
| Database | 9 | 5 | 4 |
| Cache & Queue | 7 | 4 | 3 |
| File Storage R2 | 6 | 1 | 5 |
| Backup & DR | 8 | 0 | 8 |
| Monitoring | 6 | 1 | 5 |
| Audit & Compliance | 6 | 5 | 1 |
| Seeder & Data Awal | 4 | 0 | 4 |
| **Total** | **116** | **44** | **72** |

**38% siap. 72 item perlu diselesaikan sebelum go-live.**

Item paling kritis yang membutuhkan perubahan kode (commit ke repo):
1. `docker/nginx/default.conf` — HTTPS + security headers (I2, 3.1–3.10)
2. `composer require spatie/laravel-backup` + konfigurasi (12.1–12.3)
