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

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.4
- filament/filament (FILAMENT) - v5
- laravel/framework (LARAVEL) - v13
- laravel/horizon (HORIZON) - v5
- laravel/prompts (PROMPTS) - v0
- livewire/livewire (LIVEWIRE) - v4
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- laravel/telescope (TELESCOPE) - v5
- phpunit/phpunit (PHPUNIT) - v12
- tailwindcss (TAILWINDCSS) - v4

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `php artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should cover all happy paths, failure paths, and edge cases.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files; these are core to the application.

## Running Tests

- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).

</laravel-boost-guidelines>
