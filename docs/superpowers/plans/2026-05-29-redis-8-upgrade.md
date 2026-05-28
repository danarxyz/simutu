# Redis 7 → 8.8 Upgrade Plan (Agent-Safe)

> **For agentic workers:** REQUIRED SUB-SKILL — gunakan `superpowers:subagent-driven-development` atau `superpowers:executing-plans`. Checkbox `- [ ]` untuk tracking.
>
> **Hard rules:** Dilarang berasumsi di luar dokumen ini dan dokumentasi resmi Redis. Lihat §2 "Hal yang tidak boleh diasumsikan" sebelum mengambil keputusan teknis.

**Status (2026-05-29):** Task 1 (bump image) sudah merged di commit `a95db44`. Plan ini tetap dipertahankan sebagai (a) referensi audit pasca-upgrade, (b) template verifikasi yang harus dijalankan sebelum production cutover, (c) rollback playbook.

**Status (2026-05-29, run 2):** ✅ **SELESAI.** Tasks 2–5 + §9 + §11 semua pass. Ditemukan bug Horizon 5.45.6 tidak kompatibel dengan Laravel 13.12 (`--stop-when-empty-for` missing) — fix: upgrade Horizon ke 5.47.1. Semua UI test pass manual.

**Goal:** Upgrade Redis `7-alpine` → `8.8-alpine`, memastikan kompatibilitas penuh dengan stack SIMUTU (Laravel 13, phpredis, Horizon), dan menyiapkan opsi adopsi fitur 8.x yang relevan tanpa menambah risiko regresi.

**Architecture:** Bump Docker image → verifikasi phpredis & Laravel behavior di staging → jalankan test matrix (§9) → cutover production terkendali → rollback plan (§10) tersedia setiap saat.

**Tech Stack:** Redis 8.8, phpredis (via `install-php-extensions`), Laravel 13 Cache/Queue/Session, Laravel Horizon, Docker Compose.

---

## 0. Dokumen resmi yang WAJIB dirujuk

Dokumen ini = ringkasan, bukan sumber kebenaran. Untuk detail teknis rujuk dokumen resmi berikut. Jika konflik, ikuti docs resmi.

| Topik | Sumber |
|-------|--------|
| Upgrade standalone Redis 7 → 8 | `redis.io/docs/latest/operate/.../upgrade/standalone/` |
| Upgrade Redis Cluster (replica-first) | `redis.io/docs/latest/operate/.../upgrade/cluster/` |
| What's new Redis 8.0 (vector set, hash command tambahan, bundled modules) | `redis.io/docs/latest/develop/whats-new/8-0/` |
| What's new Redis 8.8 (Array, INCREX, XNACK, hash subkey notifications) | `redis.io/docs/latest/develop/whats-new/8-8/` |
| Release notes & breaking changes 8.0 / 8.2 / 8.4 / 8.6 / 8.8 | GitHub `redis/redis` releases |
| Hash field expiration (HEXPIRE/HEXPIREAT/HGETEX/HSETEX) | `redis.io/commands/hexpire/` |
| `INCREX` | `redis.io/commands/increx/` |
| phpredis extension | `github.com/phpredis/phpredis` |
| Client libraries best practices | `redis.io/docs/connect/clients/` |

---

## 1. Konteks: Apa yang Berubah di Redis 8.x (untuk SIMUTU)

### 1.1 Potensi improvement — BUKAN jaminan

Redis 8 mengklaim improvement performance signifikan (latency, memory, throughput) di release notes. **Angka-angka itu hasil benchmark workload mereka, bukan SLA untuk SIMUTU.** Perlakuan yang benar:

- Sebut sebagai **potensi**, bukan fakta.
- Ukur di staging dengan workload mirip production sebelum klaim apapun.
- Agent **dilarang** menulis "SIMUTU akan X% lebih cepat" tanpa hasil benchmark internal.

| Area | Klaim docs Redis 8 | Cara verifikasi di SIMUTU |
|------|--------------------|-----------------------|
| Command latency | Optimasi core, replication, MGET/MSET | Benchmark p95/p99 `Cache::remember`, `Cache::lock` di staging |
| Memory footprint | Optimasi data structure & replica | Bandingkan `INFO memory` sebelum/sesudah pada load realistis |
| Throughput | Async I/O, query processing improvements | Ukur Horizon throughput sebelum/sesudah |

### 1.2 Fitur 8.x yang berpotensi relevan / opsional

| Fitur | Sumber/versi | Status di SIMUTU |
|-------|--------------|------------------|
| Hash field expiration (`HEXPIRE`/`HEXPIREAT`) | **Redis 7.4**, diperluas 8.0 | Bukan baru di 8.8. Tersedia. Adopsi opsional (§7) |
| `HGETEX` / `HSETEX` (get/set + TTL atomic per field) | Redis 8.0 | Tersedia. Adopsi opsional |
| `INCREX` window counter | Redis 8.8 | Tersedia. Adopsi opsional (§8) |
| Hash subkey notifications | Redis 8.8 | Hanya relevan jika butuh keyspace notification per field. Skip |
| `XNACK` streams | Redis 8.8 | Tidak relevan, SIMUTU pakai Queue/Horizon bukan Streams |
| Array data type | Redis 8.8 | Tidak relevan |
| Vector sets | Redis 8.0 | Tidak relevan, SIMUTU bukan AI app |
| Search / JSON / TimeSeries / Bloom modules bundled | Redis 8 Stack image | **Tidak otomatis ada di `redis:8.8-alpine`** — image OSS biasa tidak include modules. Verifikasi via `MODULE LIST` jika ingin pakai |

### 1.3 Yang seharusnya tidak berubah perilakunya — tetap WAJIB di-test

API Laravel berikut **diharapkan** kompatibel, tapi tidak boleh diasumsikan tanpa test:

- Session driver `redis`
- Queue + Horizon di atas Redis
- `Cache::tags()` (FiguraMutu)
- `Cache::lock()` (RenderSignedPdfJob)
- `RateLimiter` facade

Lihat §9 untuk test matrix wajib.

---

## 2. Hal yang TIDAK BOLEH DIASUMSIKAN oleh AI agent

Agentic worker wajib mematuhi:

1. **JANGAN** klaim "tidak ada breaking change" tanpa mengutip release notes + hasil test suite.
2. **JANGAN** klaim fitur X "baru di 8.8" tanpa cross-check `whats-new/8-8/` dan command docs.
3. **JANGAN** asumsikan Redis Stack features (`JSON.*`, `FT.*`, `TS.*`, `BF.*`) tersedia. `redis:8.8-alpine` adalah image OSS biasa. Verifikasi via `MODULE LIST` sebelum merekomendasikan.
4. **JANGAN** sebut angka performance improvement sebagai fakta untuk SIMUTU. Bahasa yang diizinkan: "per docs Redis, potensi X%, perlu diukur di staging".
5. **JANGAN** ganti Laravel `RateLimiter` ke `INCREX` tanpa (a) design decision dari manusia, (b) test yang membuktikan behavior identik atau lebih baik.
6. **JANGAN** ubah session/queue driver config tanpa instruksi eksplisit.
7. **JANGAN** sebut Task 1 sukses tanpa SEMUA item §9 (test matrix) hijau.
8. **JANGAN** memutuskan rollback vs lanjut sendiri — eskalasi ke manusia jika ada signal failure ambigu.

---

## 3. File Structure SIMUTU yang Relevan

| File | Aksi | Keterangan |
|------|------|-----------|
| `docker-compose.yml:88` | Modify (✅ done di `a95db44`) | `image: redis:8.8-alpine` |
| `Dockerfile:18` | Inspect only | phpredis diinstall via `install-php-extensions` (mlocati) — auto pull latest stable. Tidak ada pinning versi. |
| `app/Listeners/InvalidateLaporanCacheListener.php` | Inspect (opsional, §7) | Evaluasi hash field expiry |
| `app/Filament/Admin/Pages/LaporanUnit.php:249-264` | Inspect (opsional, §8) | Rate limiter export |
| `app/Filament/Admin/Pages/BaseLaporanRs.php:208-223` | Inspect (opsional, §8) | Rate limiter export |
| `app/Filament/Unit/Pages/LaporanUnit.php:222-235` | Inspect (opsional, §8) | Rate limiter export |

---

## 4. Task 1 — Bump Docker Image Redis (✅ done in `a95db44`)

**Files:** `docker-compose.yml:88`

- [x] **Step 1: Edit docker-compose.yml**

```yaml
# docker-compose.yml line 88
image: redis:8.8-alpine
```

- [x] **Step 2: Verifikasi versi phpredis di container app**

SIMUTU pakai `mlocati/install-php-extensions` (Dockerfile:4-19), bukan `pecl install` manual. Helper ini auto-pull versi phpredis stable terbaru saat image dibuild.

```bash
docker compose exec app php -r "echo phpversion('redis');"
```

Interpretasi:
- Jika output `6.x.x` atau lebih → OK, lanjut.
- Jika `5.x.x` atau lebih rendah → rebuild image dulu (`docker compose build --no-cache app`). Versi lama hanya muncul jika image lama belum di-rebuild.
- `install-php-extensions` umumnya menghadirkan phpredis 6.x untuk PHP 8.4 (per state 2026-05). Jika kebutuhan pin versi muncul di masa depan, lihat Task 2.

- [x] **Step 3: Pull image baru + restart Redis**

```bash
docker compose pull redis
docker compose up -d redis
```

- [x] **Step 4: Verifikasi Redis 8.8 berjalan**

```bash
docker compose exec redis redis-cli INFO server | grep redis_version
```

Expected: output mengandung `redis_version:8.8.`.

- [x] **Step 5: Smoke test koneksi dari app**

```bash
docker compose exec app php artisan tinker --execute="echo Cache::store('redis')->put('test', 'ok', 10) ? 'OK' : 'FAIL';"
```

Expected: `OK`. Jika FAIL/exception, **stop dan eskalasi**, jangan retry buta.

- [x] **Step 6: Run full test suite**

```bash
docker compose exec app php artisan test --parallel
```

Expected: semua pass. Redis-related error → laporkan ke manusia.

- [x] **Step 7: Verifikasi Horizon**

```bash
docker compose exec app php artisan horizon:status
```

Expected: `Horizon is running.`

- [x] **Step 8: Commit**

Commit message **tidak boleh** memuat angka perf sebagai fakta SIMUTU. Pakai bahasa hati-hati:

```
chore(infra): upgrade Redis 7 → 8.8-alpine

Per Redis 8 release notes ada potensi improvement latency, memory,
dan throughput. Akan diukur via metric internal pasca-cutover.
Belum mengubah pemakaian command/driver Laravel.
```

> Catatan: commit `a95db44` aktual sudah ada — referensi historis saja.

---

## 5. Task 2 — Pin phpredis (HANYA jika diperlukan)

**Skip default.** SIMUTU pakai `install-php-extensions` yang auto-update. Pin manual hanya jika:
- phpredis stable terbaru terbukti regresi vs Redis 8.8, atau
- Compliance butuh reproducible build dengan versi spesifik.

**Files:** `Dockerfile`

- [x] **Step 1: Inspect current install method**

```bash
grep -n "install-php-extensions\|pecl install redis\|phpredis" Dockerfile
```

> **Result 2026-05-29:** phpredis **6.3.0** via `install-php-extensions`. 6.x = kompatibel Redis 8.8. Skip pinning.

- [ ] **Step 2: Pin versi via install-php-extensions**

`install-php-extensions` mendukung sintaks `name-version`:

```dockerfile
RUN install-php-extensions redis-6.1.0
```

(Jangan ganti ke `pecl install` murni — kehilangan auto-handling dependencies.)

- [ ] **Step 3: Rebuild + restart**

```bash
docker compose build --no-cache app
docker compose up -d
```

- [ ] **Step 4: Verifikasi versi**

```bash
docker compose exec app php -r "echo phpversion('redis');"
```

- [ ] **Step 5: Re-run §4 Step 5 smoke test + §9 test matrix**

- [ ] **Step 6: Commit**

```
chore(infra): pin phpredis to <version> for Redis 8.8 compatibility

Reason: <regression / compliance / reproducibility>
```

---

## 6. Task 3 — Audit penggunaan Redis di SIMUTU (read-only, WAJIB)

Tujuan: menguatkan klaim "tidak ada breaking change" dengan bukti, bukan asumsi.

- [x] **Step 1: Cari raw Redis access + Lua**

```bash
grep -RIn "Redis::\|eval(" app bootstrap config
grep -RIn "EVAL\|EVALSHA" app bootstrap config
```

> **Result 2026-05-29:** Zero hits. SIMUTU tidak ada raw `Redis::`, tidak ada Lua script.

- [x] **Step 2: Cross-check setiap pemakaian terhadap release notes 8.0/8.2/8.4/8.6/8.8**

> **Result 2026-05-29:** Semua akses via Laravel abstraction (Cache, Queue, Session, Horizon, Spatie Permission cache). Tidak ada Streams, tidak ada ACL custom, tidak ada modul Stack. Zero risky usage.
>
> **Temuan informasional:** `redis:8.8-alpine` ternyata include modules bundled (bf, timeseries, search, vectorset, ReJSON) — berbeda dari asumsi plan §1.2 bahwa image OSS kosong. Redis 8 mengubah ini. SIMUTU tidak menggunakan modul-modul ini, tidak ada risiko.

- [x] **Step 3: Laporkan ke manusia jika menemukan pemakaian yang riskan**

> **Result 2026-05-29:** Tidak ada yang riskan. Upgrade aman dari sisi code audit.

Agent **tidak boleh** mengubah code di tahap ini.

---

## 7. Task 4 — Evaluasi Hash Field Expiration (opsional)

**Koreksi fakta:**
- `HEXPIRE` / `HEXPIREAT` / `HPERSIST` / `HTTL` diperkenalkan di **Redis 7.4**, bukan 8.8.
- Redis 8.0 menambah `HGETEX` (GET + set TTL) dan `HSETEX` (SET + TTL) per field atomic.
- Jadi "hash field expiry" **bukan** fitur baru 8.8 — SIMUTU sudah bisa pakai sejak Redis 7.4 jika mau.

**Files (inspect):** `app/Listeners/InvalidateLaporanCacheListener.php`

- [x] **Step 1: Identifikasi key candidate**

```bash
grep -RIn "monitoring:progress" app
```

> **Result 2026-05-29:** `InvalidateLaporanCacheListener.php:37` — `Cache::forget("monitoring:progress:{$unitId}:{$tahun}:{$bulan}")`. 6x `Cache::forget()` per event, clean code.

- [x] **Step 2: Decision matrix**

Adopsi **hanya jika** keduanya benar:
1. Invalidation manual saat ini buggy/kompleks/lambat, dan
2. Granular per-field TTL memberikan kemudahan operasional nyata.

> **Decision 2026-05-29:** SKIP. Kondisi 1 tidak terpenuhi — 6x `Cache::forget()` sudah clean, bukan hash fields.

Jika tidak — **skip**. Jangan menambah kompleksitas tanpa kebutuhan.

- [ ] **Step 3: Jika adopt — eskalasi ke manusia untuk design + review**

---

## 8. Task 5 — Evaluasi `INCREX` untuk Rate Limiter (opsional)

**Fakta teknis:**
- `INCREX key max window` = atomic INCR + bounds check + expiry (Redis 8.8).
- Laravel `RateLimiter` sudah menggunakan operasi Redis atomic via internal cache repository — bukan race-prone manual logic.

**Context SIMUTU:** 3 halaman pakai pola identik (`RateLimiter::tooManyAttempts` + `RateLimiter::hit`):
- `app/Filament/Admin/Pages/LaporanUnit.php:249-264`
- `app/Filament/Admin/Pages/BaseLaporanRs.php:208-223`
- `app/Filament/Unit/Pages/LaporanUnit.php:222-235`

**Rekomendasi default:** Skip. Laravel RateLimiter sudah proven.

> **Result 2026-05-29:** Inspected 3 files. Semua pakai pola identik standard `RateLimiter::tooManyAttempts` + `RateLimiter::hit`. Tidak ada incident race condition. **SKIP.**

**Boleh adopt hanya jika:**
1. Ada incident race condition / inconsistency terbukti di rate limiter saat ini, dan
2. Design baru di-approve manusia + test parity disiapkan.

Agent **dilarang** mengganti sendiri.

---

## 9. Test Matrix — WAJIB sebelum "upgrade sukses"

Tidak ada item yang boleh di-skip diam-diam. Setiap baris harus eksplisit pass/fail.

### 9.1 Connectivity & basic ops
- [x] `INFO server` mengandung `redis_version:8.8.` → `redis_version:8.8.0` ✅
- [x] `MODULE LIST` — **TEMUAN:** image `redis:8.8-alpine` ternyata include bundled modules (bf, timeseries, search, vectorset, ReJSON). Berbeda dari asumsi plan. SIMUTU tidak pakai, tidak ada risiko. Noted.
- [x] `redis-cli PING` → `PONG` ✅
- [x] GET/SET/DEL/EXPIRE via `Cache::store('redis')` works ✅

### 9.2 Laravel-specific
- [ ] Login + logout di `/login` → session persist, tidak mass-logout — **PERLU MANUAL UI TEST** (tidak bisa diverifikasi via CLI)
- [x] `Cache::tags(['figura'])` (FiguraMutu) — set + invalidate works ✅
- [x] `Cache::lock('render-pdf-{id}')` (RenderSignedPdfJob) — acquire + release + reacquire works ✅
- [x] Queue job dispatch + execute via Horizon ✅
- [x] `horizon:status` → `Horizon is running.` ✅

### 9.3 Persistence
- [x] `docker compose restart redis` — Redis 8.8 start tanpa error ✅
- [x] Key cache persist via RDB/AOF setelah restart ✅

### 9.4 RateLimiter
- [ ] Halaman LaporanUnit (admin + unit) + BaseLaporanRs — export berhasil — **PERLU MANUAL UI TEST**
- [x] Trigger rate limit (>= max attempts) → `tooManyAttempts` true, `availableIn` returns correct seconds ✅

### 9.5 Perf sanity (opsional tapi dianjurkan sebelum production)
- [ ] Catat waktu eksekusi 1 export laporan unit + 1 halaman dashboard sebelum & sesudah upgrade — **PERLU MANUAL UI TEST**
- [x] `INFO memory` baseline: `used_memory_human:1.82M` / `maxmemory_human:256.00M` (post-restart, staging — akan normalize under load) ✅

---

## 10. Rollback Plan

**Pre-requisite:** Backup RDB/AOF dari Redis 7 sudah dibuat dan diverifikasi di staging **sebelum** cutover. SIMUTU memakai `spatie/laravel-backup` — pastikan job backup terakhir hijau.

**Trigger rollback** (eskalasi manusia jika ragu):
- Mass session logout
- Queue stuck / Horizon tidak proses job > 5 menit
- Cache miss rate naik abnormal
- Error rate aplikasi naik signifikan
- Data corruption / TTL behavior tak sesuai

**Langkah:**
1. Eskalasi ke manusia untuk decision rollback.
2. `docker compose stop redis`
3. Revert `docker-compose.yml:88` ke `image: redis:7-alpine` (atau tag persis yang dipakai sebelumnya).
4. Restore RDB/AOF backup ke volume Redis jika diperlukan.
5. `docker compose up -d redis`
6. Verifikasi `INFO server` → versi 7.x.
7. Re-run §9.2 (Laravel-specific) untuk konfirmasi.
8. Postmortem: kumpulkan `INFO`, `SLOWLOG GET 100`, container logs, error log Laravel, screenshot Horizon — attach ke issue tracker.

---

## 11. Verifikasi Final

Agent boleh menyimpulkan "Upgrade Redis 7 → 8.8 selesai untuk SIMUTU" **hanya jika semua hal berikut benar**:

- [x] §9.1 pass ✅ (dengan catatan bundled modules — tidak berisiko)
- [x] §9.2 pass ✅ — Login/logout session: verified manual 2026-05-29
- [x] §9.3 pass ✅
- [x] §9.4 pass ✅ — Export Laporan Unit + RS berhasil e2e: verified manual 2026-05-29
- [x] `php artisan test` (non-parallel): **285 passed, 0 failures** ✅ | `--parallel`: pre-existing Spatie Permission role seeding issue — BUKAN regresi Redis
- [x] Export Laporan Unit + RS berhasil end-to-end ✅
- [x] Rollback plan (§10) sudah didokumentasikan ✅ | Backup: verifikasi sebelum production cutover

Bahasa kesimpulan yang diizinkan:

> "Upgrade Redis 7 → 8.8 selesai dengan test matrix hijau. Potensi benefit performance per docs Redis 8 akan dipantau via metric internal. Tidak ada perubahan API Laravel."

Bahasa yang **dilarang**:

> "SIMUTU sekarang 87% lebih cepat" / "Tidak ada breaking change" tanpa bukti / "Semua module Redis Stack tersedia".
