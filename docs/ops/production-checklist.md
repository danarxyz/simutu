# Production Readiness Checklist — SIMUTU
**Rumah Sakit Prima Medika**
Versi: 1.0 | Tanggal: 2026-05-08
**Re-verifikasi kode: 2026-07-05**

Checklist ini mencakup semua layer dari browser user hingga server.
Setiap item harus ✅ sebelum go-live.

> **Catatan re-verifikasi:** Item yang bisa dicek dari isi repo (nginx config, `docker-compose.yml`, migration, `config/*.php`, `routes/console.php`) sudah diverifikasi ulang dan statusnya diupdate. Item yang butuh akses live server (DNS, sertifikat TLS aktual, isi `.env` production/staging, UptimeRobot) **tidak bisa diverifikasi dari sesi ini** — statusnya dibiarkan apa adanya sampai ada yang mengecek langsung di server. Gunakan `docker/check-env-security.sh <path-.env>` untuk mengecek Layer 5 di server manapun.
>
> **Keputusan 2026-07-05:** Cloudflare R2 (file storage) dan email/SMTP (semua notifikasi) resmi tidak dipakai di SIMUTU. Backup database local-only diterima sebagai risiko yang sesuai skala RS Prima Medika saat ini — lihat `docs/adr/006-file-storage-local.md`.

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
| 2.1 | Nginx listen port 443 + SSL certificate terpasang | `curl -I https://simutu.rsprimamedika.com` | ⚠️ Arsitektur berubah — nginx sekarang `listen 80` saja dan redirect berdasarkan `X-Forwarded-Proto` (asumsi TLS di-terminate di reverse proxy/Tailscale di depan nginx, bukan di nginx langsung). Perlu dipastikan proxy tersebut benar-benar ada & terkonfigurasi di server production. |
| 2.2 | HTTP (port 80) redirect ke HTTPS otomatis | `curl -I http://simutu.rsprimamedika.com` → 301 | ✅ Ada di `docker/nginx/default.conf` via `X-Forwarded-Proto` check (verifikasi kode, belum dicek live) |
| 2.3 | SSL certificate valid (Let's Encrypt atau sertifikat RS) | `openssl s_client -connect simutu.rsprimamedika.com:443` | ⏳ |
| 2.4 | TLS 1.2+ only — TLS 1.0/1.1 disabled | `nmap --script ssl-enum-ciphers` | ⏳ |
| 2.5 | HSTS header di response: `Strict-Transport-Security: max-age=31536000` | `curl -I https://...` | ✅ Ada di `docker/nginx/default.conf` (verifikasi kode, belum dicek live) |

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
| 3.1 | `server_tokens off` — Nginx version tidak di-expose | `curl -I https://...` → tidak ada `Server: nginx/x.x.x` | ✅ Ada di kode (verifikasi 2026-07-05, belum dicek live) |
| 3.2 | `X-Frame-Options: SAMEORIGIN` | `curl -I https://...` | ✅ Ada di kode |
| 3.3 | `X-Content-Type-Options: nosniff` | `curl -I https://...` | ✅ Ada di kode |
| 3.4 | `X-XSS-Protection: 1; mode=block` | `curl -I https://...` | ✅ Ada di kode |
| 3.5 | `Referrer-Policy: strict-origin-when-cross-origin` | `curl -I https://...` | ✅ Ada di kode |
| 3.6 | `Permissions-Policy: geolocation=(), microphone=(), camera=()` | `curl -I https://...` | ✅ Ada di kode |
| 3.7 | `Content-Security-Policy` header | `curl -I https://...` | ✅ Ada di kode (lebih lengkap dari draft awal — sudah termasuk `fonts.bunny.net`, `ui-avatars.com`, `worker-src`, dll sesuai kebutuhan asset) |
| 3.8 | `Strict-Transport-Security` header | `curl -I https://...` | ✅ Ada di kode |
| 3.9 | `fastcgi_read_timeout 120` sudah ada | `cat docker/nginx/default.conf` | ✅ Ada |
| 3.10 | `location ~ /\.ht { deny all; }` — dot files blocked | `curl https://.../. env` → 403 | ✅ Ada |
| 3.11 | `gzip_static on` sudah ada | `cat docker/nginx/default.conf` | ✅ Ada |

**✅ Sudah diterapkan** di `docker/nginx/default.conf` (verifikasi 2026-07-05) — draft di bawah ini historis, implementasi aktual sedikit lebih lengkap (CSP menambah domain font/avatar yang dipakai app).

---

## Layer 4 — Docker & Infrastruktur

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 4.1 | Semua container `restart: unless-stopped` | `grep restart docker-compose.yml` | ✅ Sudah |
| 4.2 | Health check ada di `db` dan `redis` container | `grep healthcheck docker-compose.yml` | ✅ Sudah |
| 4.3 | `postgres_data` volume di-mount — data tidak hilang saat container restart | `docker volume inspect simutu_postgres_data` | ✅ Sudah |
| 4.4 | `redis_data` volume di-mount | `docker volume inspect simutu_redis_data` | ✅ Sudah |
| 4.5 | PHP-FPM container berjalan sebagai non-root user | `docker compose exec app whoami` → bukan `root` | ✅ `Dockerfile` punya `USER www-data` (verifikasi kode, belum dicek live) |
| 4.6 | `POSTGRES_PASSWORD` di-set via env var (bukan hardcoded) | Sudah pakai `${POSTGRES_PASSWORD}` | ✅ Sudah |
| 4.7 | `APP_ENV=production` di-set di server (bukan default `local`) | `docker compose exec app php artisan env` | ✅ `docker-compose.staging.yml` set eksplisit `APP_ENV=staging` di app/horizon/scheduler (pola sama diasumsikan berlaku untuk compose production, tidak ada di repo ini) |
| 4.8 | `.env` production tidak di-commit ke Git | `git log -- .env` → tidak ada | ✅ `.gitignore` |
| 4.9 | Port database (5432) tidak expose ke luar Docker network | `docker-compose.yml` — tidak ada `ports: 5432:5432` | ⚠️ Dev compose expose `5433:5432` (wajar, dev-only). `docker-compose.staging.yml` override `ports: []` untuk `db` — sudah benar untuk staging. |
| 4.10 | Port Redis (6379) tidak expose ke luar Docker network | `docker-compose.yml` — tidak ada `ports: 6379:6379` | ✅ Tidak ada mapping port redis di compose manapun |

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
| 5.12 | `SESSION_SAME_SITE=lax` | Default sudah lax | ✅ Default |

**Dihapus 2026-07-05:** Item MAIL/email notifikasi dan Cloudflare R2 credentials — email tidak dipakai di SIMUTU (`config('backup.notifications')` sekarang semua channel kosong, cek status backup manual), dan storage sudah final di local per `docs/adr/006-file-storage-local.md` (menggantikan rencana R2 di `docs/adr/006-file-storage-cloudflare-r2.md`, superseded).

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
| 10.5 | Queue `high`, `default`, `low` semua ada di Horizon config | `/horizon` → queues tab | ⚠️ Nama queue sudah berubah (ADR-021 Q3/Q6): sekarang `default`, `exports`, `scheduled`, `wa` — bukan `high`/`low`. Item ini perlu di-reword, bukan gagal. |
| 10.6 | Failed jobs tabel ada | `php artisan migrate:status` | ✅ Laravel default |
| 10.7 | Cache invalidation berjalan — edit DailyInput → cache clear | Input data → cek `capaian:*` key hilang | ✅ Observer pattern |

---

## Layer 11 — File Storage & Export (Local Storage)

**Update 2026-07-05:** Rencana Cloudflare R2 dibatalkan — lihat `docs/adr/006-file-storage-local.md` (menggantikan `006-file-storage-cloudflare-r2.md`). Semua file export disimpan `storage/app/private/`, auto-delete 24 jam via `CleanupExpiredExportsJob`.

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 11.1 | `FILESYSTEM_DISK=local` di semua environment | `grep FILESYSTEM_DISK .env` | ✅ Sudah |
| 11.2 | Download export via signed URL + auth (bukan public URL) | Test download → perlu login | ✅ Sudah (ownership check di `/exports/{id}/download`) |
| 11.3 | `CleanupExpiredExportsJob` menghapus file expired otomatis | Cek `routes/console.php` / job schedule | ✅ Sudah (dailyAt 02:00, lihat ADR-008 Prinsip 10) |
| 11.4 | Volume Docker `storage/` di-backup rutin (agar file export tidak hilang saat redeploy) | SOP IT RS — opsional, file export ephemeral by design | ⏳ Kebijakan IT RS |

---

## Layer 12 — Backup & Disaster Recovery

> **Update 2026-07-05:** `spatie/laravel-backup` sudah terinstall dan terkonfigurasi ke disk `local` (keputusan final, bukan sementara — lihat `docs/adr/006-file-storage-local.md`). Notifikasi email dihapus sepenuhnya (tidak dipakai di SIMUTU) — cek status backup manual via `php artisan backup:list` atau log. Sisa kerja: jadwalkan `backup:monitor`.

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 12.1 | `composer require spatie/laravel-backup` | `composer show spatie/laravel-backup` | ✅ Terinstall (`^10.2` di `composer.json`) |
| 12.2 | `config/backup.php` dikonfigurasi (disk local, retensi, password arsip) | `php artisan config:show backup` | ✅ Sudah — `'disks' => ['local']`, `BACKUP_ARCHIVE_PASSWORD` di-set, notifikasi email dihapus |
| 12.3 | `backup:run`, `backup:clean` terjadwal di console.php | `grep backup routes/console.php` | ✅ `backup:run` (dailyAt 02:45), `backup:clean` (dailyAt 02:30) |
| 12.4 | `backup:monitor` terjadwal untuk deteksi backup gagal/basi | `grep backup:monitor routes/console.php` | ❌ Belum dijadwalkan |
| 12.5 | `backup:run --only-db` berhasil, file muncul di `storage/app/backups/` | Jalankan manual, cek direktori | ⏳ |
| 12.6 | Restore dari backup berhasil | Test restore ke container DB baru | ⏳ |
| 12.7 | Pre-deploy backup dijalankan manual sebelum setiap deploy | SOP: `php artisan backup:run --only-db` | ⏳ Jadikan kebiasaan |
| 12.8 | Retensi backup: 7 hari semua, 30 hari daily, 8 minggu weekly, 4 bulan monthly | `config/backup.php` | ⏳ |
| 12.9 | Volume Docker `storage/app/backups/` di-backup ke luar server (opsional, sesuai risk appetite RS) | SOP IT RS | ⏳ Diterima sebagai risiko (local-only, keputusan 2026-07-05) |

**Yang perlu dilakukan:**
```bash
# Tambahkan schedule di routes/console.php:
# Schedule::command('backup:monitor')->dailyAt('03:00');
```

---

## Layer 13 — Monitoring & Alerting

| # | Item | Cara Verifikasi | Status |
|---|------|----------------|--------|
| 13.1 | UptimeRobot monitor aktif untuk `https://simutu.rsprimamedika.com/health` | Dashboard UptimeRobot → status hijau | ⏳ Belum setup |
| 13.2 | Alert ke IT RS jika down > 5 menit | UptimeRobot built-in alert (WA/Telegram/webhook — bukan email, lihat catatan di bawah) | ⏳ |
| 13.3 | Laravel Pulse bisa diakses di `/pulse` (admin only) | Login admin → `/pulse` | ⏳ Cek akses |
| 13.4 | Horizon dashboard di `/horizon` (admin only) | Login admin → `/horizon` → active | ✅ |
| 13.5 | Disk usage monitoring — alert jika > 80% | Setup di server (cron + UptimeRobot disk check) | ⏳ |
| 13.6 | Failed job terlihat di Horizon dashboard | `/horizon/failed` | ✅ Sudah (Horizon default) — notifikasi aktif (email/WA) belum ada |

**Catatan 2026-07-05:** SIMUTU tidak pakai email untuk notifikasi apapun (lihat ADR-021 DEP-terkait). Untuk alerting di layer ini, gunakan channel non-email yang didukung UptimeRobot (WA/Telegram/Slack/webhook) — bukan `MAIL_*`/SMTP.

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

**Update 2026-07-05:** Angka di bawah ini direvisi untuk layer yang bisa diverifikasi dari kode (TLS, Nginx, Docker, Cache & Queue, Backup). Layer lain (DNS, Environment/Secrets aktual di server, Laravel App deploy steps, Database live, File Storage R2, Monitoring, Seeder) belum direverifikasi ulang — masih perlu pengecekan langsung di server.

| Layer | Items | ✅ Siap | ❌/⚠️ Perlu Kerja |
|-------|-------|---------|---------------|
| DNS & Domain | 3 | 0 | 3 |
| TLS / HTTPS | 5 | 2 | 3 (arsitektur TLS-termination perlu dipastikan di server) |
| Nginx Web Server | 11 | 11 | 0 — **selesai di level kode** |
| Docker & Infra | 10 | 8 | 2 |
| Environment & Secrets | 12 | 4 | 8 (gunakan `docker/check-env-security.sh` untuk cek ulang di server; item MAIL/R2 dihapus 2026-07-05, tidak relevan lagi) |
| Laravel App | 8 | 0 | 8 |
| Autentikasi | 9 | 8 | 1 |
| Otorisasi RBAC | 8 | 8 | 0 |
| Database | 9 | 5 | 4 |
| Cache & Queue | 7 | 4 | 3 (nama queue di 10.5 perlu di-reword, bukan gagal) |
| File Storage (Local) | 4 | 3 | 1 — **keputusan final, bukan lagi R2** (ADR-006) |
| Backup & DR | 9 | 3 | 6 (email notif dihapus 2026-07-05; sisa: jadwalkan `backup:monitor`, test restore) |
| Monitoring | 6 | 2 | 4 (alerting non-email — lihat catatan Layer 13) |
| Audit & Compliance | 6 | 5 | 1 |
| Seeder & Data Awal | 4 | 0 | 4 |
| **Total** | **111** | **63** | **48** |

**57% siap di level kode.** Sisa 48 item mayoritas butuh aksi di server (DNS, TLS live check, `.env` production, UptimeRobot) — bukan lagi diblokir oleh keputusan produk yang menggantung (R2 dan email sudah diputuskan tidak dipakai, 2026-07-05).

Item paling kritis yang masih membutuhkan perubahan kode (commit ke repo):
1. ~~`docker/nginx/default.conf` — HTTPS + security headers~~ ✅ **Selesai**
2. ~~`composer require spatie/laravel-backup` + konfigurasi dasar~~ ✅ **Selesai** — sisa: jadwalkan `backup:monitor`
3. ~~Implementasi `config/filesystems.php` disk `r2`~~ **Dibatalkan** — SIMUTU tetap local storage (ADR-006 revisi)
4. `docs/adr/021-performance-audit.md` DEP2 — koreksi CLAUDE.md soal versi spatie/laravel-permission
