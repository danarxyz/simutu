# AGENTS.md — SIMUTU

Hospital quality-indicator system (RS Prima Medika). Laravel 13 + Filament v5, two panels, PostgreSQL + Redis + Horizon, PDF via Gotenberg, WhatsApp via KaiwaAI.

UI language is Indonesian. Code identifiers mix English and Indonesian (`capaian`, `laporan`, `kamus`, `mapping`); follow whatever the surrounding file uses instead of renaming.

---

## 1. Commands

Toolchain is **not installed on the host** (no `php`, no `composer`, no `vendor/`, no `.env`). Everything runs inside Docker.

Postgres and Redis are **not** part of this compose file. They belong to the shared-infrastructure stack (`D:/Projects/shared-infrastructure-rspm`) and are reached over the external `shared_infra_net` network. Start that stack first or `docker compose up` here fails looking for the network.

```bash
cd ../shared-infrastructure-rspm && docker compose up -d && cd -
cp .env.example .env            # DB_PASSWORD and REDIS_PASSWORD must be filled
docker compose up -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

SIMUTU owns Redis slots `14` (default/session) and `15` (cache), plus the `simutu:` key prefix. The allocation table lives in the shared-infrastructure repo at `docs/01-OPERATIONS.md`; claim a slot there before using it.

| Task | Command |
|---|---|
| Full test suite | `docker compose exec app php artisan test --compact` |
| One file | `docker compose exec app php artisan test --compact tests/Feature/Services/LaporanServiceTest.php` |
| One method | `docker compose exec app php artisan test --compact --filter=test_name` |
| Lint check | `docker compose exec app ./vendor/bin/pint --test` |
| Lint fix | `docker compose exec app ./vendor/bin/pint` |
| Frontend build | `npm run build` (dev: `npm run dev`) — runs on the host, not in a container |
| Logs | `docker compose exec app php artisan pail` |

CI (`.github/workflows/ci.yml`) runs three jobs: `php artisan test`, `./vendor/bin/pint --test`, then a GHCR docker build on `main`/`staging` only. Pint has no `pint.json`; it uses the Laravel preset defaults. `composer test` clears config first, which matters (see below).

Notable: `brianium/paratest` is installed but nothing wires `--parallel`; the suite runs serially.

### App URLs (local)
`http://localhost:8014/admin`, `/unit`, `/health` (JSON db+redis probe), Vite on `:5173`. Port `8014` is SIMUTU's allotted slot on the shared host; override with `HTTP_PORT` only if you know no other RSPM app claims it. Shared infra exposes Postgres on `127.0.0.1:5432` and Redis on `127.0.0.1:6379`.

**The app never sends email.** Password resets go out over WhatsApp, login is by username, there is no email verification, and no `Mailable` exists. `MAIL_MAILER=log`; no mail catcher is wired up anywhere. Don't add one until a real mail path exists.

---

## 2. Architecture

### Two Filament panels, one user table
- `/admin` — roles `admin` (full) and `manajemen` (read-only). Resources in `app/Filament/Admin`.
- `/unit` — roles `pengisi_data_unit` (operator, mobile) and `penanggungjawab_unit` (unit PIC, desktop). Resources in `app/Filament/Unit`.
- Shared auth pages live in `app/Filament/Pages/Auth` (`Login`, `EditProfile`, `ChangePassword`) and are reused by both panels.
- Panel access is decided in `User::canAccessPanel()` (app/Models/User.php:80). `FilamentAuthenticate` redirects wrong-panel users to that panel's login, which renders a "wrong panel" state instead of a 403. `LoginResponse` routes by role and force-redirects to `/{panel}/change-password` when `password_change_required`.
- The role list is exactly: `admin`, `manajemen`, `pengisi_data_unit`, `penanggungjawab_unit` (`RolesAndPermissionsSeeder`). `manajemen` was renamed from `direktur`; older docs may still say `direktur`.

### Data model chain
```
Book (year, status draft|active|archived)
  └─ BookIndicator (pivot Book↔Indicator, holds snapshot_data JSON)
       └─ IndicatorUnitMapping (book_indicator_id + unit_id)
            ├─ DailyInput   (mapping_id + input_date, unique)
            ├─ PdsaRecord   (quarterly follow-up)
            └─ AtlRecord    (follow-up plan)
SubmissionPeriod (book_id + unit_id + period_month + period_year, unique) gates writing
```

`BookIndicator` **extends `Pivot`** but has `$incrementing = true` and its own `id`, so it is used as a normal parent for `IndicatorUnitMapping`. `snapshot_data` freezes the indicator wording/target at the time it was added to a book, so historic reports don't shift when the master indicator is edited later (ADR-008).

### Reporting flow
`LaporanService` (app/Services/LaporanService.php, ~940 lines) is the single source of truth for every capaian calculation. It caches into Redis, with keys shaped `{app.name}:capaian:{mappingId}:{year}:{month}` plus unit/RS/quarterly/snapshot variants and unprefixed `monitoring:progress:*` keys. `RateCalculation` (bound to `CalculationStrategy` in `AppServiceProvider::register`) does the actual arithmetic.

Cache invalidation has exactly one path:
```
DailyInput saved/deleted → DailyInputObserver → DailyInputChanged event → InvalidateLaporanCacheListener
```
If you add a new cache key in `LaporanService`, add its `Cache::forget()` to that listener; nowhere else.

### Exports and signatures
Export rows track state via `ExportStatus` (processing → ready → rendering → signed → completed, plus failed/expired/superseded). PDFs render through Gotenberg (`spatie/laravel-pdf`), Excel through `maatwebsite/excel`. Signing re-renders the PDF with signature images overlaid (`RenderSignedPdfJob`). Report content is hashed (`computeReportHash`) so a signed document can be detected as stale.

Files live on the **`local` disk** (`storage/app/private/...`) served through authorised routes in `routes/web.php`, not on any cloud bucket. Older docs mention Cloudflare R2 and `temporaryUrl()`; there is no `r2` disk in `config/filesystems.php`. `spatie/laravel-backup` also writes to `local`.

### WhatsApp (KaiwaAI)
`WaNotificationService` fans out `WaEventType` cases (19 of them) to unit PICs, guarded by `WaQuotaService` (monthly/daily/per-recipient caps) and `WaCircuitBreaker`. Two events are tier-1 and bypass an open breaker: `RevisionRequestSubmitted`, `SubmissionLocked`. Outbound sends go through `KaiwaApiService` (`POST /messages`, header `X-API-Key`, phone numbers must be E.164 without a leading `+` or `0`). Inbound delivery/device callbacks hit `POST /webhook/wa/{secret}/status|device`, which are exempt from CSRF but rate-limited via the `wa-webhook` limiter defined in `AppServiceProvider::boot`. Webhooks are registered through `POST /webhooks` by `WaConnectionService::registerWebhooks()` (the "Daftarkan ulang webhook" action), which reuses the same secret that sits in the callback path so KaiwaAI's `X-Webhook-Signature` HMAC can be verified. The whole `/webhooks` CRUD exists despite being undocumented (`GET`/`POST` on the collection, `GET`/`PUT`/`DELETE` on an item), so registration skips URLs already registered and active, reactivates a disabled one with `PUT` rather than re-`POST`ing it, and deletes SIMUTU's own addresses left over from a rotated secret — matched strictly against `{app.url}/webhook/wa/{secret}/{status|device}` so other apps sharing the KaiwaAI account are never touched; the URLs can still be pasted into the dashboard by hand, and unsigned callbacks are accepted for that case. KaiwaAI has no endpoint to delete a queued message or validate numbers, so queued messages cannot be recalled. Delivery outcomes are NOT webhook-only: KaiwaAI never emits `message.sent`, does not dispatch `message.failed`, and silently sets a webhook `is_active=false` after repeated delivery failures, so `ReconcileQueuedWaMessages` (every 5 min, `scheduled` lane) polls `GET /messages/{id}` for rows stuck in `queued` past a 5-minute grace period and closes them out after 24h. It deliberately leaves the circuit breaker alone — the outcomes it reads can be hours old, and `PollWaDevice` already tracks device health every minute.

### Queues
Four lanes; jobs pick theirs in the constructor with `$this->onQueue(...)`:

| Queue | Timeout | Tries | Used by |
|---|---|---|---|
| `default` | 60s | 3 | signature image processing, ad-hoc |
| `exports` | 660s | 3 | PDF/Excel/Kamus export + assembly |
| `scheduled` | 360s | **1** | cron-driven generation, cleanup, monitors |
| `wa` | 30s | 3 | KaiwaAI send, polling, reconcile |

`scheduled` has `tries: 1` on purpose: those jobs are idempotent via `ScheduledJobRun` bookkeeping (`TracksScheduledJobRun`), and an unbounded retry loop on a failing scheduled job once filled the disk.

The timeouts above come from the Horizon supervisors in `config/horizon.php`, which run in **staging and production only**. Locally the `worker` container runs a single `queue:work` across all four queues with one shared 660s timeout, because nine PHP processes for an idle dev machine cost ~560 MB and buy nothing. Every job also declares its own `$timeout`, so per-job limits still hold either way. There is no `/horizon` dashboard locally.

Cron lives in `routes/console.php`. Raw `Schedule::exec()` entries are wrapped in the OS `timeout` utility because Laravel's `Event` has no `->timeout()`.

---

## 3. Non-obvious rules

**Test suite refuses to run outside sqlite `:memory:`.** `tests/TestCase::refreshApplication()` hard-exits if `database.default` isn't sqlite. A cached `bootstrap/cache/config.php` overrides `phpunit.xml` env and once truncated production data. If you see the `!! REFUSING TO RUN TESTS !!` banner, run `php artisan config:clear`. `docker/entrypoint.sh` only caches config when `APP_ENV=production` for the same reason.

**Global scopes are the tenancy boundary.** `UnitScope` (filters on `unit_id`) applies to `IndicatorUnitMapping` and `SubmissionPeriod`; `MappingUnitScope` (filters through the `mapping` relation) applies to `DailyInput`, `PdsaRecord`, `AtlRecord`. Both are no-ops for `admin`/`manajemen` and only restrict unit roles. Background code (observers, listeners, jobs, services) runs without a user, so it must call `withoutGlobalScope(...)` explicitly — there are ~100 such calls, concentrated in `LaporanService`, `MonitoringPengisian`, and the observers. Adding a query in a service without the bypass silently returns everything or nothing depending on who triggered it.

**`N=0, D=0` means "no patients", not zero percent.** It is a legal input, but every aggregation filters `denominator_value > 0` before summing (ADR-011). UI renders empty results as `-`, never `0%`. `N <= D` is enforced in three places and all three must stay in sync: the `DailyInput::booted()` saving hook, `Livewire\Unit\DailyInputForm::save()`, and the Postgres CHECK `chk_daily_inputs_n_lte_d`.

**Enum values backed by Postgres CHECK constraints need a migration.** Adding a case to `RevisionStatus` without updating `revision_requests_status_check` broke a job in production. `tests/Feature/Integrity/EnumConstraintSyncTest.php` audits this, but it **skips silently under sqlite** — it needs a reachable Postgres, so it does not protect you in CI. Register any new CHECK-backed enum in `enumBackedConstraints()`.

**Submission periods are only created by `SubmissionPeriodService`** (`ensureForUnit` / `ensureForBook`). Triggers are `IndicatorUnitMappingObserver::saved()`, book activation, and the daily `app:sync-submission-periods` safety net. Never create the row inline. Related: a unit is created `is_active=false` and cannot be activated until it has an indicator mapped in the active book (`Unit::hasActiveIndicators()`), because an active-but-unmapped unit renders an Input Harian screen indistinguishable from a legitimately locked one (ADR-022).

**Fail-closed states must stay distinguishable.** "Not configured yet" and "legitimately locked" must never render the same, and a dead-end button (one that opens a form with no selectable options) is a bug, not a cosmetic issue.

**Login is by `username`, never email.** Auth must go through `Auth::attempt()` / the Filament guard, never `Hash::check()` directly (ADR-017). Rate limit is 5 attempts → 600s lock, bypassable only via `DISABLE_RATE_LIMIT=true` in dev. `AuthLockService` handles soft (temporary) vs hard (permanent) locks. `users.password` is **not** nullable any more (migration `2026_06_10_183543`), despite what older notes say; `auth_provider` still defaults to `local`.

**Production guards in `AppServiceProvider::boot()`:** `key:generate` and `cache:clear` are prohibited, `DB::prohibitDestructiveCommands()` blocks `migrate:fresh`/`db:wipe` even with `--force`, and `Worker::$stopOnLostConnection = false` keeps workers alive across Redis blips (the tradeoff: a permanently dead Redis stalls the queue with no alert).

**Model conventions:** most models use PHP attributes (`#[Fillable([...])]`, `#[ScopedBy([...])]`, `#[ObservedBy(...)]`) rather than `protected $fillable`. Three older models (`BookKamusDocument`, `BookKamusSection`, `IndicatorValidation`) still use properties. Observers are mostly registered centrally in `AppServiceProvider::boot()`, except `RevisionRequest` which uses the attribute — check both places when tracing side effects.

**`DailyInput::result()` is a computed accessor**, not a column. Never add a stored percentage.

**Rich text is sanitised at the model layer.** `PdsaRecord::boot()` runs `strip_tags()` with an allow-list on every text field on save. Do the same for new rich-text fields; don't rely on the editor.

**Activity log enrichment is global.** `Activity::creating` in `AppServiceProvider` attaches IP, user agent, and causer roles. Models add a human label through `tapActivity()` (`subject_label`), which is what the audit log UI displays. New logged models should implement it.

**Filament defaults are configured globally**, not per resource: `Select::native(false)`, standard icons/labels for `create`/`save`/`cancel`/`saveDraft` actions, and Indonesian delete confirmation modals. Don't re-specify these per action.

**`manajemen` read-only enforcement** is the `ManajemenReadonly` trait on admin resources (Book, Indicator, Unit, User, WaNotificationRule), which denies create/edit/delete/restore authorisation. Add the trait to new admin resources that `manajemen` can see.

---

## 4. Testing

PHPUnit (not Pest), two suites: `tests/Unit` (pure, tiny) and `tests/Feature` (the bulk, ~110 files). Feature tests are organised by subject: `Admin/`, `Unit/`, `Services/`, `Jobs/`, `Livewire/`, `Observers/`, `Resources/`, `Pages/`, `Integrity/`, and `Principles/`.

`tests/Feature/Principles/` is a regression fence around the business invariants, not ordinary feature coverage: SSOT of `LaporanService`, `BookIndicator` snapshotting, target-type semantics, and `N=0 D=0` exclusion. If a change makes one of those fail, the change is wrong, not the test.

Conventions seen throughout:
- `use RefreshDatabase;` plus `protected bool $seed = true;` and `protected string $seeder = RolesAndPermissionsSeeder::class;` (the base `TestCase` already sets both, but tests restate them).
- Filament page tests set the panel explicitly in `setUp()`: `Filament::setCurrentPanel(Filament::getPanel('unit'))`.
- Livewire components and Filament pages are driven with `Livewire::test(...)`.
- Test names are snake_case starting with `test_`; no attributes.
- Models are built explicitly through the Book → BookIndicator → IndicatorUnitMapping chain (factories exist for the leaves, but `BookIndicator::create` with `snapshot_data` is written by hand).
- HTTP-calling services are faked with `Http::fake()`; Redis-backed services (quota, circuit breaker) use the array cache from `phpunit.xml`.

`CACHE_STORE=array` in `phpunit.xml` and `config/cache.php` maps the `redis` store to `array` when `APP_ENV=testing`, so `Cache::store('redis')` works in tests without a Redis server. Tests that assert on caching call `Cache::flush()` in `setUp()`.

---

## 5. Frontend

Filament v5 (Livewire v4 + Alpine + Tailwind v4). Vite has four entrypoints: `resources/css/app.css`, one theme per panel (`resources/css/filament/{admin,unit}/theme.css`), and `resources/js/app.js`. Both panels force `->darkMode(false)` and brand colour `#F3900F`.

Some heavy screens exist twice: a thin Filament `Page` in `app/Filament/*/Pages` that mounts a Livewire component in `app/Livewire` holding the real logic (e.g. `MonitoringPengisian`). Follow that split for anything with non-trivial interactivity.

`DESIGN.md` is a binding design system, not decoration. The rules that break things if ignored: shadows only on modals, no `0%` for empty data, `tabular-nums` on every numeric table cell, focus is a 2px outline (never a glow), skeletons instead of spinners, and no em dashes in Indonesian UI copy. `PRODUCT.md` describes the four user personas; the operator persona is explicitly non-technical, which is why WhatsApp reminders exist at all.

Prefer Filament built-ins (Wizard, `RestoreAction`, `TrashedFilter`, `Notification`, `rateLimit`) over hand-rolled equivalents.

---

## 6. Gotchas

- `prototype/` (static HTML/JS) is deprecated; don't copy from it. It isn't in the tree any more but is still referenced in older notes.
- `docs/adr/` currently contains only ADR-022. Code comments cite ADR-008, 011, 012, 015, 017, 022 — the rest of the documents are gone, so the comments are the surviving record. Preserve them when editing.
- `CLAUDE.md` and `AI_AGENTS.md` are referenced by `.github/copilot-instructions.md` but were deleted in commit `c60d9ad`. This file replaces them.
- `.agents/` and `.claude/skills/` are gitignored; anything there is local-only.
- Migrations run automatically at container start (`php artisan migrate --force --isolated`), so a broken migration fails the boot rather than producing a half-migrated app.
- Postgres-only migrations guard with `if (DB::connection()->getDriverName() !== 'pgsql') return;` because the test suite is sqlite. Any raw `DB::statement` DDL needs that guard, and its effect will therefore be untested.
- Timezone is `Asia/Makassar`, locale `id`. Month names in reports use `translatedFormat()`.
- `Setting::get(SettingKey)` is cached for an hour and self-invalidates on save; read settings only through that accessor so the typed default and cast apply.
- FPDI (`setasign/fpdi`, free parser) cannot read cross-reference streams, which is what Word, Canva, and PDF compressors produce. Kamus uploads go through `PdfNormalizer::ensureReadable()`, which rewrites such files with Ghostscript (`gs`, installed explicitly in the `Dockerfile`) before they are stored. Never call `new Fpdi` on an uploaded file directly: `KamusPdfAssembler::mergePdfs()` silently skips PDFs it cannot parse.
- Every mapping UI (book Matrix Pemetaan, "Kelola Unit", `MappingMatrixPage`) must offer inactive units. New units are always created inactive and can only be activated once mapped (ADR-022), so an `is_active = true` filter there leaves a new unit with no screen it can be mapped from.
- Filament's `fillForm()` fills nothing when Livewire components are driven from tinker instead of PHPUnit, so the form fails validation as if empty. The `data:` argument of `callTableAction()` did not apply for `kelolaUnit` even under PHPUnit. Use `set('data', ...)`, or `mountTableAction()` + `set('mountedActions.0.data.…')` + `callMountedTableAction()`, as `BookResourceTest` does.
- `BookIndicator::snapshot_data` is cast to `array`: pass `$indicator->toArray()`, never `json_encode(...)`. An encoded string is stored as JSON-in-JSON and every `$snapshot['judul_indikator']` reader fails; migration `2026_09_15_110000` unwraps rows written that way.
- The unit monthly report prints four signature boxes in a fixed order (Mengetahui, Verifikator, Disetujui oleh, Disusun oleh) and always prints all four, even when nobody is assigned. Only `Export::REQUIRED_SIGNATURE_SLOTS` (`disusun_oleh`, `disetujui`) hold the document back, and only for `type = laporan_unit_pdf`; every other export still waits for all of its slots. "Disetujui oleh" is the unit's own supervisor (`units.atasan_user_id` / `jabatan_atasan`), not a `SignatureRole`, because it differs per unit while `SignatureRole` only scopes to unit/rs/all.
- Form `maxLength` must not exceed the column. sqlite ignores varchar lengths, so a value that fits the form but not a Postgres `varchar(255)` passes every test and fails only in production with a generic error. `indicators.formula` is built from numerator + denominator and is `text` for that reason.
