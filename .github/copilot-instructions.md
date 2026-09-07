# Copilot Instructions — SIMUTU

## Build, test, lint
- Install PHP deps: `composer install`
- Install JS deps: `npm ci`
- Build assets: `npm run build` (dev: `npm run dev`)
- Run full tests: `php artisan test --compact` (CI uses `php artisan test`)
- Run a single test file: `php artisan test --compact tests/Feature/SomeTest.php`
- Run a single test method: `php artisan test --compact --filter=testName`
- Lint (Pint): `./vendor/bin/pint --test` (fix: `./vendor/bin/pint`)
- Docker local runs use: `docker compose exec app php artisan test` and `docker compose exec app ./vendor/bin/pint --test`

## High-level architecture
- Laravel 13 app with Filament v5 **multi-panel** UI: `/admin` for `admin`/`direktur`, `/unit` for `unit_operator`/`unit_manager`. Resources live under `app/Filament/Admin` and `app/Filament/Unit`; auth is shared.
- Business logic is centralized in Services (notably `app/Services/LaporanService.php`) with Observers/Events/Listeners for cache invalidation.
- PostgreSQL is the primary DB; Redis backs cache and queues; Horizon runs queue workers; a dedicated scheduler container runs cron tasks.
- Exports/backups are stored in Cloudflare R2; PDF generation uses Gotenberg; WhatsApp notifications go through KaiwaAI and are queued jobs.

## Key conventions
- **SSOT for calculations:** all capaian/indicator calculations must live in `LaporanService` (no ad-hoc sums in controllers, widgets, jobs, or views).
- **Cache invalidation:** only via `DailyInputObserver → DailyInputChanged → InvalidateLaporanCacheListener`. Do not scatter `Cache::forget()`.
- **Daily input rules:** `N=0, D=0` is allowed and excluded from monthly aggregation; enforce `N <= D` at UI + FormRequest + DB constraint.
- **Auth rules:** login by `username`; always use `Auth::attempt()/Auth::user()`; `users.password` is nullable with `auth_provider` default `local`.
- **Model rules:** `BookIndicator` **extends Pivot**; `DailyInput` has a computed `result()` accessor (no stored column).
- **Global scope:** `UnitScope` applies to `IndicatorUnitMapping`, `SubmissionPeriod`, `DailyInput`, `PdsaRecord`, `AtlRecord`; avoid bypassing it.
- **Exports & signed URLs:** use `Storage::disk('r2')->temporaryUrl(...)`; exports are queued and tracked via export history.
- **Filament UI:** prefer built-ins (Wizard, RestoreAction/TrashedFilter, Notification, rateLimit) over custom implementations.
- **Deprecated:** do not copy from `prototype/` (static HTML/JS is deprecated).

## Project-specific docs
- Read **CLAUDE.md** and **AI_AGENTS.md** for mandatory rules and ADR pointers; **AGENTS.md** is the task map.
