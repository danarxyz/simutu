# AGENTS.md — Claude Code Orchestration Guide
# SIMUTU — Sistem Indikator Mutu RS Prima Medika

## Cara Membaca File Ini
File ini adalah panduan eksekusi untuk Claude Code agent.
Setiap task punya konteks, input, output, dan verifikasi yang jelas.

---

## Sebelum Mulai Task Apapun

1. Baca `CLAUDE.md` — context proyek dan aturan wajib
2. Baca `AI_AGENTS.md` — engineering rules dan anti-pattern
3. Query Context7 untuk library yang akan digunakan
4. Cek task sebelumnya sudah selesai sebelum mulai task berikutnya

---

## FASE 1 — Skeleton

### Task 1.1 — Docker Compose
**Input:** `docs/architecture/system-architecture.md`, `docs/ops/operations.md`
**Output:** `docker-compose.yml` di root project
**Instruksi:**
- Services: app (php:8.5-fpm-alpine), webserver (nginx:alpine), db (postgres:18-alpine), redis (redis:7-alpine), horizon, scheduler, mailpit, gotenberg (gotenberg/gotenberg:8)
- Gotenberg tidak expose port ke host — internal only via `http://gotenberg:3000`
- PostgreSQL tidak bind port ke host di production
**Verifikasi:** `docker compose config` tidak error

### Task 1.2 — Install Packages
**Input:** `docs/ops/tech-stack.md`
**Output:** `composer.json` updated, packages installed
**Instruksi:**
```bash
composer require filament/filament:"^5.0" -W
composer require spatie/laravel-permission:^6.0
composer require spatie/laravel-activitylog:^4.0
composer require maatwebsite/excel:^4.0
composer require spatie/laravel-pdf
composer require laravel/horizon:^5.0
composer require laravel/telescope --dev
```
**Verifikasi:** `composer show | grep -E "filament|spatie|maatwebsite"` menampilkan semua package

### Task 1.3 — Environment Setup
**Input:** Tidak ada
**Output:** `.env` configured
**Instruksi:**
- DB_CONNECTION=pgsql, DB_HOST=db, DB_PORT=5432
- CACHE_DRIVER=redis, QUEUE_CONNECTION=redis
- GOTENBERG_URL=http://gotenberg:3000
- HASH_DRIVER=argon2id di `config/hashing.php`
- SESSION_LIFETIME=120
**Verifikasi:** `php artisan config:show database` menampilkan PostgreSQL

---

## FASE 2 — Database & Models

### Task 2.1 — Migration: users
**Input:** `docs/erd/schema.dbml` tabel `users`
**Context7:** Query `/websites/laravel_13_x` → "migration nullable column argon2id password"
**Output:** `database/migrations/xxxx_create_users_table.php`
**Kolom kritis:** `username` (unique, not null), `password` (nullable), `auth_provider` (default 'local'), `signature_path` (nullable), `email` (nullable)
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.2 — Migration: units
**Input:** `docs/erd/schema.dbml` tabel `units`
**Output:** `database/migrations/xxxx_create_units_table.php`
**Kolom kritis:** `pic_user_id` (nullable FK → users, set null on delete)
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.3 — Migration: unit_user
**Input:** `docs/erd/schema.dbml` tabel `unit_user`
**Output:** `database/migrations/xxxx_create_unit_user_table.php`
**Kritis:** unique constraint `(user_id, unit_id)`
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.4 — Migration: indicators
**Input:** `docs/erd/schema.dbml` tabel `indicators`
**Output:** `database/migrations/xxxx_create_indicators_table.php`
**Kritis:** 21 field, `draft_data` (json nullable), `target_type` (default 'maximize'), soft delete
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.5 — Migration: books
**Input:** `docs/erd/schema.dbml` tabel `books`
**Output:** `database/migrations/xxxx_create_books_table.php`
**Kritis:** `status` enum (draft/active/archived), partial unique index via raw SQL:
```sql
CREATE UNIQUE INDEX books_year_active_unique ON books (year) WHERE status = 'active';
```
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.6 — Migration: book_indicators
**Input:** `docs/erd/schema.dbml` tabel `book_indicators`
**Output:** `database/migrations/xxxx_create_book_indicators_table.php`
**Kritis:** `snapshot_data` (json not null), unique `(book_id, indicator_id)`
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.7 — Migration: indicator_unit_mappings
**Input:** `docs/erd/schema.dbml` tabel `indicator_unit_mappings`
**Output:** `database/migrations/xxxx_create_indicator_unit_mappings_table.php`
**Kritis:** unique `(book_indicator_id, unit_id)`
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.8 — Migration: daily_inputs
**Input:** `docs/erd/schema.dbml` tabel `daily_inputs`
**Output:** `database/migrations/xxxx_create_daily_inputs_table.php`
**Kritis:** unique `(mapping_id, input_date)`, CHECK constraint `denominator_value >= 0 AND (denominator_value > 0 OR numerator_value = 0)` via raw SQL
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.9 — Migration: submission_periods
**Input:** `docs/erd/schema.dbml` tabel `submission_periods`
**Output:** `database/migrations/xxxx_create_submission_periods_table.php`
**Kritis:** unique `(book_id, unit_id, period_month, period_year)`, `opened_by` FK nullable
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.10 — Migration: pdsa_records
**Input:** `docs/erd/schema.dbml` tabel `pdsa_records`
**Output:** `database/migrations/xxxx_create_pdsa_records_table.php`
**Kritis:** unique `(mapping_id, trigger_quarter, trigger_year_start)`
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.11 — Migration: atl_records
**Input:** `docs/erd/schema.dbml` tabel `atl_records`
**Output:** `database/migrations/xxxx_create_atl_records_table.php`
**Kritis:** unique `(mapping_id, period_month, period_year)`
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.12 — Migration: settings
**Input:** `docs/erd/schema.dbml` tabel `settings`
**Output:** `database/migrations/xxxx_create_settings_table.php`
**Kritis:** unique `key`
**Verifikasi:** `php artisan migrate --pretend` tidak error

### Task 2.13 — Run semua migrations
**Instruksi:** `php artisan migrate`
**Verifikasi:** `php artisan migrate:status` semua `Ran`

### Task 2.14 — Models
**Input:** `docs/erd/erd.md`, `docs/engineering/ELOQUENT_STANDARDS.md`
**Context7:** Query `/websites/laravel_13_x` → "eloquent pivot model custom columns"
**Output:** Semua model di `app/Models/`
**Kritis:**
- `BookIndicator` → `extends Pivot` (BUKAN extends Model)
- `DailyInput` → Accessor `result()` on-the-fly
- Relasi `enteredBy()`, `openedBy()`, `picUser()` → semua pakai `->withTrashed()`
- `UnitScope` → diterapkan ke `IndicatorUnitMapping`, `SubmissionPeriod`, `DailyInput`, `PdsaRecord`, `AtlRecord`
**Verifikasi:** `php artisan tinker` → `User::first()` tidak error

### Task 2.15 — Observers & Events
**Input:** `docs/adr/008-software-engineering-principles.md` section 4
**Output:** `app/Observers/`, `app/Events/`, `app/Listeners/`
**Kritis:** `DailyInputObserver` → `DailyInputChanged` → `InvalidateLaporanCacheListener`
**Verifikasi:** `php artisan event:list` menampilkan event

### Task 2.16 — Seeders
**Input:** `docs/erd/erd.md` section Settings
**Output:** `database/seeders/`
**Kritis:**
- `SettingsSeeder`: `grace_period_days = 5`, `admin_wa_number = ""`
- `RolesAndPermissionsSeeder`: 4 role — `admin`, `unit_operator`, `unit_manager`, `direktur`
- `AdminUserSeeder`: 1 akun admin default, `auth_provider = 'local'`
**Verifikasi:** `php artisan db:seed` sukses

---

## FASE 3 — Auth & RBAC

### Task 3.1 — Filament Auth
**Input:** `docs/adr/015-enterprise-rbac-security-ui.md`, `docs/adr/017-auth-extensibility-baseline.md`
**Context7:** Query `/websites/filamentphp_5_x` → "customize login page username field rate limiting"
**Output:** `app/Filament/Auth/Login.php`, Filament panel config
**Kritis:**
- Field login: `username` (bukan `email`)
- Override `rateLimit(5, 600)` via `WithRateLimiting` trait
- Session `SESSION_LIFETIME=120` di `.env`
**Verifikasi:** Buka browser → halaman login muncul dengan field "Username"

---

## FASE 4 — LaporanService

### Task 4.1 — LaporanService + CalculationStrategy
**Input:** `docs/adr/008-software-engineering-principles.md`, `docs/engineering/SERVICE_STANDARDS.md`
**Context7:** Query `/websites/laravel_13_x` → "cache remember redis TTL"
**Output:** `app/Services/LaporanService.php`, `app/Contracts/CalculationStrategy.php`, `app/Services/Calculations/RateCalculation.php`
**Method wajib:**
- `getCapaianBulanan(int $mappingId, int $tahun, int $bulan): array`
- `getCapaianBulananUnit(int $unitId, int $tahun, int $bulan): Collection`
- `getCapaianBulananRS(int $bookId, int $tahun, int $bulan): array`
- `getAgregatTriwulan(int $mappingId, int $tahun, int $triwulan): array`
**Kritis:** Cache key format sesuai ADR-008, `round($val, 2)` strip trailing zeros
**Verifikasi:** Unit test semua formula lulus

---

## Cara Memberikan Task ke Claude Code

### Format prompt yang efektif

```
Kerjakan [Task X.Y] dari AGENTS.md.

Sebelum mulai:
1. Baca CLAUDE.md
2. Baca input file yang disebutkan di task
3. Query Context7 untuk [library yang digunakan]

Setelah selesai:
1. Jalankan verifikasi yang disebutkan di task
2. Update CLAUDE.md dengan catatan apa yang dibuat
```

### Tips

- **Satu task satu sesi** — jangan gabung beberapa task sekaligus
- **Selalu sebut file input** — Claude Code perlu tahu harus baca apa
- **Minta verifikasi** — jangan anggap selesai sebelum verifikasi dijalankan
- **Kalau ada error** — paste error message lengkap, jangan hanya bilang "error"
