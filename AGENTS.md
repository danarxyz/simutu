# AGENTS.md — SIMUTU

Hospital quality-indicator system (RS Prima Medika). Laravel 13 + Filament v5, two panels, PostgreSQL + Redis + Horizon, PDF via Gotenberg, WhatsApp via KaiwaAI.

UI language is Indonesian. Code identifiers mix English and Indonesian (`capaian`, `laporan`, `kamus`, `mapping`); follow whatever the surrounding file uses instead of renaming.

---

## 1. Commands

Toolchain is **not installed on the host** (no `php`, no `composer`, no `vendor/`, no `.env`). Everything runs inside Docker.

Postgres, Redis, and Gotenberg are **not** part of this compose file. They belong to the shared-infrastructure stack (`D:/Projects/shared-infrastructure-rspm`) and are reached over the external `shared_infra_net` network. Start that stack first or `docker compose up` here fails looking for the network. Gotenberg moved there because other RSPM apps need it too and the image is 2.4 GB; if the stack is down, PDF exports fail to connect while everything else keeps working.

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
- **Superadmin is a flag, not a role.** `users.is_superadmin` sits on top of the `admin` role, so every `hasRole('admin')` check still applies unchanged. `UserPolicy::update` normally forbids an admin from editing another admin (account takeover: linking an admin to your own SDM identity, or resetting their password while the temp password shows on screen); a superadmin is the one exception, and superadmins still cannot manage each other. Delete/restore/forceDelete of admins stay forbidden for everyone. The flag is not fillable and not in any form: grant it only with `php artisan user:superadmin {username}` (`--revoke` to remove). `User::isSuperadmin()` also requires the `admin` role, so a demoted account keeps nothing. `ResetPasswordAction` and `ForcePasswordChangeAction` authorise through the same `update` ability; never gate them on role alone again.

### SSO karyawan (Sistem SDM)
**The way in.** There is no separate SIMUTU password for employees: a SIMUTU account *is* an SDM employee an admin registered. With SSO on, `/login` is two steps and never asks "SDM account or SIMUTU account?", because employees do not know which kind they have. Step 1 asks only for a username or NIP; `Login::continueWithUsername()` then decides. A linked account (`sdm_user_id` set) goes to the SDM portal with `login_hint` set to its **SDM** username (fetched via `SdmDirectory::find`, which may differ from the SIMUTU username), so the employee only types a password there. An input unknown to SIMUTU but an exact username/NIP match in the SDM directory (`findByLogin`, rate-limited per IP) also goes to SDM, where an unregistered employee ends on the "tanpa akses" page. Everything else, local accounts and unknown input alike, gets a password field on the same page; unknown input must stay indistinguishable from a local account so the form cannot be used to enumerate usernames. Username wins over NIP when both match different accounts, in step 1 and in `getCredentialsFromFormData()` alike; a NIP is used only when exactly one account holds it. (One unordered `username = X OR nip = X` query used to pick either, and accounts sharing an initial password would open.)

**Every trip to SDM is bound to the person typed in step 1.** Without `login_hint`, SDM issues a code for whoever owns the portal session in that browser, with no password: an admin who stayed logged in to the portal once made an employee land in the admin's SIMUTU account. So step 1 stores both the hint (`SdmLoginController::LOGIN_HINT_KEY`) and the expected SDM id (`EXPECTED_KEY`); `/auth/sdm/redirect` without both bounces to `/login` instead of leaving (old bookmarks, cached login pages), and a failed profile lookup shows "portal tidak bisa dihubungi" rather than leaving without a hint. The callback refuses any SDM id other than the expected one, creates no session, and chains to the SDM logout with a message naming who was signed in at the portal. That check does not depend on SDM honouring the hint; never relax it. The hint itself is only a convenience, read with `pull()` and dropped unless it matches SDM's rule (`SdmDirectory::isValidLoginHint`, `A-Za-z0-9._-`, max 100, `\z` anchored). `tests/Feature/Auth/SdmLoginStressTest.php` fakes a portal that ignores the hint and runs randomised journeys against this invariant.

The normal SSO login routes remain guest-only in behavior: while a SIMUTU session is alive (14 days), a login callback changes nothing, so on a shared PC SIMUTU still belongs to the last person who did not log out. The existing callback also accepts the separately state-bound signature reauthentication return for the same authenticated actor; that path may sign only its pending slot and never changes the SIMUTU session identity. Logout remains the only way to end that session.

**`redirect_uri` sent to SDM must be registered there, exactly.** SDM matches it byte for byte against `SDM_API_CLIENTS`, and production only lists `/auth/sdm/callback`. TTD confirmation once sent `/auth/sdm/signature/callback`, so every Verifikator signature ended on a bare "400 Bad Request" at the portal while all tests stayed green. `SdmRedirectContractTest` fails if any URL built by `SdmDirectory` uses another path; register a new address at SDM first, then add it there. SDM mirrors this with a randomised test in `SsoLoginHintTest` whose allowlist matches production.

`/login?lokal=1` shows username + password at once, skipping the decision: the way in when the SDM portal is dead, and for linked accounts that still have an old SIMUTU password. It is read once in `mount()` into `$localMode`, since later Livewire requests do not carry the page query. Keep at least one unlinked admin account with a known password before enabling SSO anywhere.

`SdmDirectory` talks to the SDM portal's API v2 (`POST /api/v2/sso/exchange`, `GET /api/v2/employees`), authenticated with a server-side `X-Client-Key` header. Two base URLs on purpose: `SDM_API_URL` is server to server (container name), `SDM_PUBLIC_URL` is where the employee's browser is sent. Empty `SDM_API_URL` or `SDM_API_CLIENT_KEY` disables the whole thing: `/login` stops bouncing, renders the password form again, and even linked accounts can log in with a password if one was ever reset. That is the way back if the portal disappears for a long stretch.

`SdmLoginController` redirects to `{SDM}/sso/authorize`, then matches the `state` it stored in the session with `pull()` on callback. SDM echoes `state` back **without checking it**, so that comparison is the only CSRF protection on this flow; never drop it, and never stop using `pull()`.

**Passing SSO is not permission to enter SIMUTU.** Not every hospital employee manages quality indicators. The callback only looks up `users.sdm_user_id` (nullable, unique) and never creates an account. An employee with no link lands on `/auth/sdm/tanpa-akses`, a real page naming them and pointing at the admin's WhatsApp — not a red message on the login form, which would read as "my password is wrong" when the password was fine. "Not linked yet", "linked but deactivated" and "locked" stay three distinguishable states because the admin action each needs is different.

Linking is done by admins in the user form (`UserResource` section 1). Picking an employee refetches the profile from SDM rather than trusting the browser, and fills only the fields the admin left blank. Role, unit assignment, and jabatan TTD are never taken from SDM: SDM hierarchy is employment rank, not a quality role. Employees already linked to another account are hidden from the picker instead of being rejected after save, because `unique sdm_user_id` fails with a database message that explains nothing.

Accounts created through a link get a random 40-char password nobody is ever told (`users.password` is NOT NULL) and `auth_provider = 'sdm'`. Unlinking one strands it with no way in unless a password is set, so clearing the employee picker reveals the Akses Akun section on the edit form (optional there; empty keeps the old hash). A password an admin types for someone else sets `password_change_required`, like Reset Password; on their own account it does not, and `EditUser` refreshes the session's `password_hash_*` so `AuthenticateSession` does not log them out. Saving the unlink without a password still warns to set one or run Reset Password. The SDM password cannot be copied over: SIMUTU never sees it and the SDM API does not expose it.

**Linking does not revoke a password, and the fallback path must never reject a linked account.** Accounts that predate SSO still have a password their owner knows. An earlier version turned linked accounts away from the password form and pointed them at the SSO button; that locked an admin who had linked themselves out of `?lokal=1` exactly when they needed it. Lock state, failure counters, Reset Password, and Paksa Ganti Password all stay fully in effect for linked accounts; the two paths coexist on the same account by design.

`auth_provider` is a human-facing label only. `users.sdm_user_id` is what actually decides anything; do not branch auth logic on `auth_provider`.

Logout chains to `{SDM}/sso/logout` for everyone, not just linked users — by the time `LogoutResponse` runs Filament has already killed the session, so there is no identity left to branch on. Without the chain the SDM session survives and the SSO button walks straight back in, which on a shared unit PC means logout did not log anyone out.

Full setup, portal registration, and operational notes: `docs/sso-karyawan.md`. The upstream contract lives in the `sistem-sdm` repo at `docs/API_V2_AUTH.md`.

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

Cache invalidation has exactly one listener, with two triggers:
```
DailyInput saved/deleted → DailyInputObserver → DailyInputChanged event → InvalidateLaporanCacheListener
BookIndicator snapshot_data updated → BookIndicatorSnapshotChanged event → InvalidateLaporanCacheListener::onSnapshotChanged (whole year)
```
If you add a new cache key in `LaporanService`, add its `Cache::forget()` to that listener; nowhere else.

### Exports and signatures
Export rows track state via `ExportStatus` (processing → ready → rendering → signed → completed, plus failed/expired/superseded). PDFs render through Gotenberg (`spatie/laravel-pdf`) at `GOTENBERG_URL=http://shared_gotenberg:3000`, a **shared-infrastructure** service rather than a SIMUTU container. Only the `/forms/chromium/convert/html` route is used; Kamus PDF merging is done by FPDI in PHP, not by Gotenberg. The Times New Roman fonts the reports are set in live in that repo at `gotenberg/fonts/` — without them a PDF still returns HTTP 200 and silently uses a substitute face, so font problems there surface as "the report looks different", never as an error. Excel goes through `maatwebsite/excel`. Signing re-renders the PDF with signature images overlaid (`RenderSignedPdfJob`). Report content is hashed (`computeReportHash`) so a signed document can be detected as stale.

Files live on the **`local` disk** (`storage/app/private/...`) served through authorised routes in `routes/web.php`, not on any cloud bucket. Older docs mention Cloudflare R2 and `temporaryUrl()`; there is no `r2` disk in `config/filesystems.php`. `spatie/laravel-backup` also writes to `local`.

### WhatsApp (KaiwaAI)
`WaNotificationService` fans out `WaEventType` cases (19 of them) to unit PICs, guarded by `WaQuotaService` (monthly/daily/per-recipient caps) and `WaCircuitBreaker`. Two events are tier-1 and bypass an open breaker: `RevisionRequestSubmitted`, `SubmissionLocked`. Outbound sends go through `KaiwaApiService` (`POST /messages`, header `X-API-Key`, phone numbers must be E.164 without a leading `+` or `0`). Inbound delivery/device callbacks hit `POST /webhook/wa/{secret}/status|device`, which are exempt from CSRF but rate-limited via the `wa-webhook` limiter defined in `AppServiceProvider::boot`. Webhooks are registered through `POST /webhooks` by `WaConnectionService::registerWebhooks()` (the "Daftarkan ulang webhook" action), which reuses the same secret that sits in the callback path so KaiwaAI's `X-Webhook-Signature` HMAC can be verified. The whole `/webhooks` CRUD exists despite being undocumented (`GET`/`POST` on the collection, `GET`/`PUT`/`DELETE` on an item), so registration skips URLs already registered and active, reactivates a disabled one with `PUT` rather than re-`POST`ing it, and deletes SIMUTU's own addresses left over from a rotated secret — matched strictly against `{app.url}/webhook/wa/{secret}/{status|device}` so other apps sharing the KaiwaAI account are never touched; the URLs can still be pasted into the dashboard by hand, and unsigned callbacks are accepted for that case. KaiwaAI has no endpoint to delete a queued message or validate numbers, so queued messages cannot be recalled. Delivery outcomes are NOT webhook-only: KaiwaAI never emits `message.sent`, does not dispatch `message.failed`, and silently sets a webhook `is_active=false` after repeated delivery failures, so `ReconcileQueuedWaMessages` (every 5 min, `scheduled` lane) polls `GET /messages/{id}` for rows stuck in `queued` past a 5-minute grace period and closes them out after 24h. It deliberately leaves the circuit breaker alone — the outcomes it reads can be hours old, and `PollWaDevice` already tracks device health every minute.

### Web Push (PWA notifications)
Separate from WhatsApp and deliberately not routed through `WaNotificationService`: no quota, no circuit breaker, no `WaSendLog`. `WebPushService` signs payloads with VAPID (`services.webpush.*`, keys in `.env`) and posts to each row in `push_subscriptions` (one row per device, `endpoint` unique). A `404`/`410` response means the subscription is permanently dead and the row is deleted; any other failure is logged and kept, since a transient FCM outage must not unsubscribe anyone.

**Never regenerate the VAPID keypair on a running install.** Every existing subscription silently stops receiving, with no error anywhere.

The browser side is `public/sw.js` (`push`, `notificationclick`, `pushsubscriptionchange`) plus `resources/js/push.js` mounted as the Alpine component `simutuPush` by `resources/views/components/push-prompt.blade.php`, rendered at `BODY_END` in both panels. Bump `VERSION` in `sw.js` whenever its handlers change, otherwise browsers keep the old worker. Permission is only requested from a click; `Notification.permission === 'denied'` renders nothing at all rather than a dead button. `pushsubscriptionchange` re-subscribes but does **not** POST the result: the worker has no CSRF token, and exempting `/push/subscribe` would let anyone register a device against someone else's account. The page syncs on next load instead.

`POST /push/subscribe` takes a browser-supplied URL and the server later posts to it, so it is an SSRF sink: without a guard an authenticated user can point it at `169.254.169.254`, another container, or any internal host and have the reminder job fetch it on schedule. `App\Rules\PushEndpoint` closes that by requiring `https` and matching the host against an allowlist of real push services (FCM, Mozilla, Apple, Windows), comparing with `$host === $allowed || str_ends_with($host, '.'.$allowed)` so `fcm.googleapis.com.penyerang.test` is rejected. Add a host there rather than loosening the rule. `p256dh`/`auth` are validated as base64url and `content_encoding` is limited to `aesgcm`/`aes128gcm`; both keys and the endpoint sit in the model's `$hidden` so they never leak through a serialised response. `PushSubscription::MAX_DEVICES_PER_USER` caps rows per user and prunes the least recently used, and the routes are throttled (20/min subscribe, 6/min test).

Every WhatsApp notification is mirrored to a phone notification, controlled by `SettingKey::PushMirrorWa`. The two channels complement each other rather than compete: push is free and instant but has no delivery receipt, WhatsApp costs money and is capped but actually arrives. The mirror therefore runs **before** the KaiwaAI checks and ignores quota, circuit breaker, cooldown, and `WaSendLog` entirely, so a unit is still told something when the sender number is down or the monthly cap is spent. It reuses the same `WaNotificationRule` recipients so there is never a second recipient list to drift out of sync; the only deliberate differences are `wa_opt_out`, which refuses WhatsApp and not in-app notifications, and the phone number, which is irrelevant here. A rule's `only_incomplete` condition **is** honoured, because that one is about whether the reminder is relevant at all rather than about which channel carries it. Message text comes from `WaEventType::pushTemplate()`, a one-sentence version of the WhatsApp body without the greeting or the link: notification trays truncate after two lines, and the link is redundant since tapping already opens `appPath()`. An inactive `WaTemplate` silences both channels, so that check runs **before** the mirror: an admin who turns a template off must not keep seeing it arrive on phones. A `Cache::add` marker keyed by event, scope, reporting period, and day (month for tier-1 events) keeps one occurrence to one notification per channel. The reporting period belongs in that key: a unit can submit validation for September and October on the same day, and a date-only key would swallow the second one.

Push requires HTTPS (`localhost` exempted), and **iOS only delivers to an installed PWA**, which is why the install prompt exists. Installation is never forced: the card only appears if the browser fires `beforeinstallprompt`, and a dismissal is remembered in `localStorage`.

`SendDailyInputReminderJob` runs twice daily (`scheduled` lane, hours configurable via `SettingKey::PushReminder*`) and nudges units with no `DailyInput` row for today. Presence of the row is what counts, not its values: `N=0, D=0` is a valid "no patients" entry and must stop the reminder (ADR-011). One notification per unit, not per indicator, and both rounds share a `tag` so the evening reminder replaces the afternoon one instead of stacking. A `Cache::add` marker keyed by round and date makes it idempotent, matching the `tries: 1` policy of the lane.

Its candidate query must mirror the Input Harian screen (`DailyInputResource`): active book, active mapping, nothing else. **Do not filter on `indicators.periode_pengumpulan_data`.** That column records the analysis period, not the entry rhythm — every mapped indicator in production reads `bulanan` while Input Harian still asks for a value every day, so filtering it to `harian` silently matches zero rows and no reminder is ever sent.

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

That wrapper is also why the three PHP services set `init: true` in the `x-php` anchor. `schedule:run` exits before the `timeout` process it spawned, so `timeout` is reparented to PID 1 — which is PHP, and PHP does not reap. Every finished `timeout` then stays a zombie, one per `horizon:snapshot` run, and production once accumulated ~1,400 of them in four days. Zombies consume PID slots for the **whole host**, so a full `pid_max` stops every other app on the server too, not just SIMUTU. `init: true` puts `docker-init` at PID 1 to reap them, and `docker-compose.staging.yml` inherits it because that overlay only replaces `build`/`entrypoint`/`volumes`/`command`. Never drop `init: true`, and never remove the `timeout` wrapper to "fix" the zombies instead — a hung `backup:run` would then hold a scheduler slot forever. `->runInBackground()` is not used anywhere and is not the cause, despite what older notes claim. Reproduction and verification: `docs/perbaikan-zombie-simutu-scheduler.md`.

### Backup and external monitoring
`backup:run` (02:45) and `backup:monitor` (07:00) are scheduled; spatie's own notification channels stay empty because there is no mailer. `App\Listeners\NotifyAdminOfBackupProblem` listens to `BackupHasFailed`, `CleanupHasFailed` and `UnhealthyBackupWasFound` directly and alerts admins (bell + WA to `AdminWaNumber`). It is registered explicitly in `AppServiceProvider` and its methods are deliberately named `on*`, not `handle*`: listener auto-discovery in `app/Listeners` would otherwise register it a second time. It must never throw, since it runs inside the backup command. `HeartbeatJob` (every 5 min, `scheduled` lane) pings `HEARTBEAT_URL`, an external dead man's switch that fires when scheduler, Redis or Horizon die and every internal alert dies with them. `deploy.sh` takes a `pre-deploy-*` DB-only backup before replacing containers because migrations run automatically on start. SIMUTU does not ship backups off the server itself: the database lives in `shared_postgres`, whose off-site copy is handled by the `shared_backup` container in shared-infrastructure-rspm; uploaded files in `storage/app` currently have no off-site copy. Setup, restore tests and disaster recovery: `docs/runbook-backup-restore.md`.

---

## 3. Non-obvious rules

**Test suite refuses to run outside sqlite `:memory:`.** `tests/TestCase::refreshApplication()` hard-exits if `database.default` isn't sqlite. A cached `bootstrap/cache/config.php` overrides `phpunit.xml` env and once truncated production data. If you see the `!! REFUSING TO RUN TESTS !!` banner, run `php artisan config:clear`. `docker/entrypoint.sh` only caches config when `APP_ENV=production` for the same reason.

**Global scopes are the tenancy boundary.** `UnitScope` (filters on `unit_id`) applies to `IndicatorUnitMapping` and `SubmissionPeriod`; `MappingUnitScope` (filters through the `mapping` relation) applies to `DailyInput`, `PdsaRecord`, `AtlRecord`. Both are no-ops for `admin`/`manajemen` and only restrict unit roles. Background code (observers, listeners, jobs, services) runs without a user, so it must call `withoutGlobalScope(...)` explicitly — there are ~100 such calls, concentrated in `LaporanService`, `MonitoringPengisian`, and the observers. Adding a query in a service without the bypass silently returns everything or nothing depending on who triggered it.

**`N=0, D=0` means "no patients", not zero percent.** It is a legal input, but every aggregation filters `denominator_value > 0` before summing (ADR-011). UI renders empty results as `-`, never `0%`. `N <= D` is enforced in the `DailyInput::booted()` saving hook, `InputHarian`, `Livewire\Unit\DailyInputForm::save()`, `CreateDailyInput`, the Monitoring correction form, and the Postgres CHECK `chk_daily_inputs_n_lte_d`; keep them in sync. The one exception is `indicators.boleh_lebih_dari_100` (finance ratios such as Cost Recovery Rate): it is copied into the book snapshot, read through `BookIndicator::bolehMelebihi()`, requires `D > 0` (no "no patients" entry), and reaches the CHECK through `daily_inputs.boleh_lebih`, which only the model hook may set. Percent chart axes and target symbols must therefore not assume 100 is the ceiling.

**The unit of measure (`satuan_pengukur`) has one source: the book.** Read it with `BookIndicator::satuan()` / `resolveSatuan()` and print values with `capaian_label`, `akumulasi_label`, or `targetLabel()`. Never append `'%'` to a capaian or target, never hard-code `× 100`, and never read `indicators.satuan_pengukur` where a book row exists: Input Harian once did, so operators typed counts without a denominator for an indicator the report still treated as a percentage, and every incident dropped out of the report. Snapshots stay frozen (ADR-008) with one exception: when an indicator's unit changes, `Indicator::saved` → `SatuanBukuService` copies the unit **together with** its target, target type, and N/D wording into draft and active books, because a unit without its target turns "100%" into "100 kejadian". Changing only a title or target still does not touch any book, and archived books are never touched automatically. `php artisan indikator:audit-satuan` reports mismatches (edits made through raw SQL bypass the hook) and dictionary entries that cannot be computed; `--perbaiki` fixes the mismatches, `--termasuk-arsip` includes archived books but leaves their targets alone. `rasio` and `indeks` are N/D with no multiplier, and N ≤ D is enforced, so they cannot exceed 1: a target of 76.61 or 100 on them can never be met. `SatuanPengukurKonsistenTest` guards all of this.

**Enum values backed by Postgres CHECK constraints need a migration.** Adding a case to `RevisionStatus` without updating `revision_requests_status_check` broke a job in production. `tests/Feature/Integrity/EnumConstraintSyncTest.php` audits this, but it **skips silently under sqlite** — it needs a reachable Postgres, so it does not protect you in CI. Register any new CHECK-backed enum in `enumBackedConstraints()`.

**Submission periods are only created by `SubmissionPeriodService`** (`ensureForUnit` / `ensureForBook`). Triggers are `IndicatorUnitMappingObserver::saved()`, book activation, and the daily `app:sync-submission-periods` safety net. Never create the row inline. Related: a unit is created `is_active=false` and cannot be activated until it has an indicator mapped in the active book (`Unit::hasActiveIndicators()`), because an active-but-unmapped unit renders an Input Harian screen indistinguishable from a legitimately locked one (ADR-022).

**Fail-closed states must stay distinguishable.** "Not configured yet" and "legitimately locked" must never render the same, and a dead-end button (one that opens a form with no selectable options) is a bug, not a cosmetic issue.

**Login is by `username`, never email** on the fallback path; the normal path is the SDM portal and asks nothing here. Auth must go through `Auth::attempt()` / the Filament guard, never `Hash::check()` directly (ADR-017). Rate limit is 5 attempts → 600s lock, bypassable only via `DISABLE_RATE_LIMIT=true` in dev. `AuthLockService` handles soft (temporary) vs hard (permanent) locks. `users.password` is **not** nullable any more (migration `2026_06_10_183543`), despite what older notes say. `auth_provider` defaults to `local` and is `sdm` for accounts linked to the employee portal; it is a label for humans, not a branch in auth code — the thing that actually decides whether SSO works is `users.sdm_user_id`.

**Sessions last 14 days** (`SESSION_LIFETIME=20160`), so tapping a push reminder does not land on a login screen. Filament's "remember me" is deliberately unused: Laravel writes that cookie with `forever()` (~5 years) and ignores `session.lifetime`, so the 14-day bound would not actually hold. `AuthenticateSession` is registered on both panels, which is what makes a password change invalidate the other devices — keep it there. The idle-timeout modal (`components/session-timeout`) derives its countdown from `config('session.lifetime')` and needs no separate update.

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
- A new `SettingKey` needs a row in **both** a migration and `SettingsSeeder`. `SystemSettings::save()` writes through `Setting::firstWhere('key', $k)?->update(...)`, so a missing row makes the whole save a silent no-op: the form reports success and nothing changes. Reading `Setting::get()` from `routes/console.php` must also be wrapped in `rescue(..., $default, report: false)`, since that file is loaded during `artisan migrate` on a fresh database, before the table exists.
- FPDI (`setasign/fpdi`, free parser) cannot read cross-reference streams, which is what Word, Canva, and PDF compressors produce. Kamus uploads go through `PdfNormalizer::ensureReadable()`, which rewrites such files with Ghostscript (`gs`, installed explicitly in the `Dockerfile`) before they are stored. Never call `new Fpdi` on an uploaded file directly: `KamusPdfAssembler::mergePdfs()` silently skips PDFs it cannot parse.
- Every mapping UI (book Matrix Pemetaan, "Kelola Unit", `MappingMatrixPage`) must offer inactive units. New units are always created inactive and can only be activated once mapped (ADR-022), so an `is_active = true` filter there leaves a new unit with no screen it can be mapped from.
- Filament's `fillForm()` fills nothing when Livewire components are driven from tinker instead of PHPUnit, so the form fails validation as if empty. The `data:` argument of `callTableAction()` did not apply for `kelolaUnit` even under PHPUnit. Use `set('data', ...)`, or `mountTableAction()` + `set('mountedActions.0.data.…')` + `callMountedTableAction()`, as `BookResourceTest` does.
- `BookIndicator::snapshot_data` is cast to `array`: pass `$indicator->toArray()`, never `json_encode(...)`. An encoded string is stored as JSON-in-JSON and every `$snapshot['judul_indikator']` reader fails; migration `2026_09_15_110000` unwraps rows written that way.
- The unit monthly report prints four signature boxes in a fixed order (Mengetahui, Verifikator, Disetujui oleh, Disusun oleh) and always prints all four, even when nobody is assigned. Only `Export::REQUIRED_SIGNATURE_SLOTS` (`disusun_oleh`, `disetujui`) hold the document back, and only for `type = laporan_unit_pdf`; every other export still waits for all of its slots. "Disetujui oleh" is the unit's own supervisor (`units.atasan_user_id` / `jabatan_atasan`), not a `SignatureRole`, because it differs per unit while `SignatureRole` only scopes to unit/rs/all.
- Form `maxLength` must not exceed the column. sqlite ignores varchar lengths, so a value that fits the form but not a Postgres `varchar(255)` passes every test and fails only in production with a generic error. `indicators.formula` is built from numerator + denominator and is `text` for that reason.
- Filament modal actions in tests: `callAction('x', [...])` with inline data does not fill the modal form either, so validation fails ("... wajib diisi") or nothing is saved. Mount first, set each field, then call: `->mountAction('x')->set('mountedActions.0.data.field', $v)->callMountedAction()`; for table actions use `mountTableAction` / `callMountedTableAction`. A helper that loops over an array with `set()` per field keeps it short.
- Empty values render as `-` in views, never an em dash, and no test asserts the placeholder character, so changing it is safe. Em dashes inside code comments and WhatsApp message bodies are left alone.
- A full test run takes 30+ minutes serially. Editing a view or class while it runs can fail unrelated tests with "method does not exist" (the class was loaded before the edit). Re-run the single file before treating it as a real failure.
