# SIMUTU — Project Context untuk Claude Code

## ⚡ WAJIB DIBACA SEBELUM MULAI CODING

Baca file ini sampai selesai. Semua aturan di sini bersifat **mandatory** — bukan saran.

---

## 📖 CONTEXT7 — WAJIB DIGUNAKAN

**Sebelum mengimplementasi fitur apapun yang melibatkan library eksternal, WAJIB query Context7 terlebih dahulu.**

### Kapan harus query Context7

- Sebelum membuat Filament Resource, Form, Table, Widget, Action, atau Page
- Sebelum menggunakan Livewire component atau attribute baru (`#[Lazy]`, `#[Computed]`, `#[Url]`, dll)
- Sebelum menggunakan Spatie Permission atau Activitylog
- Sebelum mengimplementasi export Excel atau PDF
- Sebelum menggunakan Laravel feature yang mungkin berubah di versi terbaru (Queue, Scheduler, Cache, dll)
- Kapanpun tidak yakin apakah suatu fitur tersedia atau bagaimana cara pakainya

### Cara query Context7

```
# Step 1: resolve library ID
mcp__context7__resolve-library-id("Filament")

# Step 2: query dokumentasi spesifik
mcp__context7__query-docs("/websites/filamentphp_5_x", "how to create wizard multi-step form")
```

### Library IDs yang sering dipakai

| Library | Context7 ID |
|---------|-------------|
| Laravel 13 | `/websites/laravel_13_x` |
| Filament v5 | `/websites/filamentphp_5_x` |
| Livewire v4 | `/websites/livewire_laravel_4_x` |
| PostgreSQL 18 | `/websites/postgresql_18` |
| Spatie Permission v7 | `/websites/spatie_be_laravel-permission_v7` |
| Spatie Activitylog v4 | `/spatie/laravel-activitylog` |
| Laravel Excel | `/websites/laravel-excel` |
| Laravel Horizon | `/laravel/horizon` |

### Contoh workflow yang benar

```
Task: "Buat Filament Resource untuk Unit"

1. Query Context7: mcp__context7__query-docs("/websites/filamentphp_5_x", "create resource with soft delete restore action")
2. Baca hasilnya → temukan RestoreAction::make(), TrashedFilter::make()
3. Implementasi menggunakan API yang ditemukan
4. JANGAN skip step 1 meski merasa sudah tahu
```

---

## 🚫 JANGAN BANGUN ULANG YANG SUDAH ADA

Hal berikut **sudah tersedia** — gunakan langsung, jangan implementasi dari nol:

| Kebutuhan | Cara yang Benar |
|-----------|----------------|
| Rate limit login | Override `rateLimit()` via Filament `WithRateLimiting` trait |
| Session timeout | `SESSION_LIFETIME=120` di `.env` |
| Argon2id password | `'driver' => 'argon2id'` di `config/hashing.php` |
| Download export (auth-gated, local storage) | `/exports/{id}/download` route — cek `auth()->id()` + ownership, stream dari `storage/app/private/`. **BUKAN** R2/signed URL (dibatalkan, lihat ADR-006) |
| Wizard multi-step | `Wizard::make([Wizard\Step::make(...)])` — Filament built-in |
| Soft delete + restore | `RestoreAction::make()` + `TrashedFilter::make()` — Filament built-in |
| Confirmation + input | `Action::make()->requiresConfirmation()->form([...])` |
| Toast notifikasi | `Notification::make()->title('...')->success()->send()` |
| Race condition firstOrCreate | `catch (UniqueConstraintViolationException $e)` — Laravel 10+ |
| Strip trailing zeros | `rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.')` |
| Unsaved changes alert (Create/Edit) | Panel-level `->unsavedChangesAlerts()` — sudah aktif di kedua panel |
| Dirty state guard untuk custom Page | Pattern di `InputHarian` — `public bool $isDirty` + `livewire:navigate` listener + teleported modal |
| Kirim WA notif | `WaNotificationService::dispatchForUnit($unitId, $event, $vars)` — JANGAN panggil Fonnte API langsung |
| Auto-assign signer pada export PDF | `SignatureRole::forExportType($type)` di `ExportLaporanPdfJob` — slot statis (verifikasi/mengetahui), orang dinamis via tabel `signature_roles` |
| Audit log subject label | Implement `tapActivity()` di Model — `$activity->properties->put('subject_label', ...)` untuk display di AuditLogResource |
| Seed data demo lengkap (semua fitur) | `php artisan db:seed --class="Database\Seeders\DemoDataSeeder"` — orkestrator idempotent, tidak terikat `isLocal()`, aman di VPS staging. Memanggil foundation + DevSeeder + FullDataSeeder + 5 seeder gap (SignatureRole, ExportHistory, WaSendLog, ActivityLog, Notification) |
| Form admin panjang | Sectioned single-page (`Section` collapsible mirror infolist) + helper domain + `->live()` smart defaults + sticky action bar (theme.css). Pola di `IndicatorResource::form()`. Hindari Wizard untuk form admin yang butuh cross-check antar bagian. |
| Buat/pastikan SubmissionPeriod bulan berjalan untuk unit | `SubmissionPeriodService::ensureForUnit($unit)` / `::ensureForBook($book)` — SSOT, dipanggil dari observer mapping + aktivasi buku + job harian. JANGAN `SubmissionPeriod::firstOrCreate()` langsung di tempat lain (lihat ADR-022) |
| Cek unit siap diaktifkan | `Unit::hasActiveIndicators()` + `Unit::hasPic()` — unit tidak bisa diaktifkan lewat `EditUnit::toggleActive` tanpa keduanya. PIC wajib karena 12 dari 18 event WA (`resolvePicRecipient()`) gagal senyap tanpa `pic_user_id` (lihat ADR-022 §5) |

---

## 📁 TENTANG PROYEK

**SIMUTU** — Sistem Indikator Mutu **Rumah Sakit Prima Medika**.
Menggantikan proses manual Excel + folder sharing.

Detail lengkap: `docs/prd.md` | Panduan agent: `AI_AGENTS.md` | Roadmap: `DEVELOPMENT_ROADMAP.md`

---

## 🛠️ TECH STACK

| Layer | Teknologi | Versi |
|-------|-----------|-------|
| Runtime | PHP | 8.5 |
| Framework | Laravel | 13.x |
| Admin Panel | Filament | v5 |
| Reaktivitas | Livewire | v4 (bundled) |
| JS | Alpine.js | v3 (bundled) |
| CSS | Tailwind CSS | v4 (bundled) |
| Grafik | Chart.js | v4 |
| RBAC | Spatie Laravel Permission | v7 |
| Audit Log | Spatie Laravel Activitylog | v4 |
| Export Excel | Laravel Excel (maatwebsite) | v3.1 |
| Export PDF | spatie/laravel-pdf + Gotenberg | v2 |
| Notifikasi WA | Fonnte API | - |
| Queue Monitor | Laravel Horizon | v5 |
| Database | PostgreSQL | 18.x |
| Cache & Queue | Redis | 7.x |
| Web Server | Nginx | Alpine |

**Infrastruktur:** Docker + Docker Compose
**CI/CD:** GitLab CI, GitFlow Lite (`feature/*` → `develop` → `main`)

---

## 🔐 FILAMENT MULTI-PANEL ARCHITECTURE (Fase 3 — RBAC)

**Keputusan:** Multi-panel dengan shared auth (bukan single-panel).
**Alasan:** Role personas memiliki kebutuhan UI/UX berbeda (admin desktop, operator mobile, manager desktop).

### Panel Structure

#### `/admin` Panel
**Roles:** `admin`, `manajemen`

| Role | Akses | Fitur |
|------|-------|-------|
| `admin` | Full CRUD | Kelola Unit, User, Indikator, Buku Tahunan, Pemetaan, Monitoring, Audit Log, Settings |
| `manajemen` | View-only | Baca laporan RS, dashboard RS, export PDF/Excel RS — **TIDAK bisa** create/update/delete apapun |

**Resources & Pages:** Unit, User, Indicator, Book (Buku Tahunan), MappingMatrix, MonitoringPengisian, BaseLaporanRs (INM / IMP-RS / IMP-Unit), ExportHistory, AntrianTtd, FiguraMutu, AuditLogResource, RevisionRequests, WaTemplate, WaNotificationRule, WaNotificationLog, SignatureRole, Settings

**Authorization:**
- `canAccessPanel()` → `hasAnyRole(['admin', 'manajemen'])`
- `canAccess()` per Resource → admin allow all, manajemen deny create/update/delete/custom actions

#### `/unit` Panel
**Roles:** `pengisi_data_unit`, `penanggungjawab_unit`

| Role | Akses | Fitur |
|------|-------|-------|
| `pengisi_data_unit` | Input harian | Dashboard Unit, Input Data, Kalender, Backfill, Laporan Unit (read-only), Kamus Indikator (read) |
| `penanggungjawab_unit` | Unit + planning | Dashboard Unit, Laporan Unit, Kamus Indikator (read), PDSA (create/edit), Figura Mutu, Tren Unit |

**Resources & Pages Shared:** Dashboard Unit, LaporanUnit, ExportHistory, AntrianTtd, AuditLogResource (read-only)  
**Operator Only:** InputHarian (Filament Page custom dengan dirty state guard manual), RiwayatHarian, RevisionRequestResource  
**Manager Only:** PdsaRecordResource, AtlRecordResource, FiguraMutu

**Authorization:**
- `canAccessPanel()` → `hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit'])`
- `canAccess()` per Resource → conditional on role
- **Global Scope:** Semua query otomatis filtered `WHERE unit_id IN (auth()->user()->units())` via `UnitScope`

### Login Flow

**Single Login Page** (`/login`) → post-auth redirect berdasarkan role:
- `admin` / `manajemen` → `/admin`
- `pengisi_data_unit` / `penanggungjawab_unit` → `/unit`

**Implementation:** Custom `LoginResponse` class yang cek role dan redirect ke panel yang tepat.

### Implementasi Checklist — ✅ SELESAI

Multi-panel live, Resources organized `Admin/Unit`, RBAC per role, `unsavedChangesAlerts()` aktif, sidebar orange hover/active (OKLCH hue `63.055`), export ActionGroup `primary`, User Management validations. Semua selesai.

### Catatan

- **ADR-015 Single Portal:** Masih terpenuhi — shared login, satu auth session, bukan multi-login
- **ADR-013 Responsive:** Tidak berubah — tiap panel still responsive, organized by role/persona
- **Shared Auth Guard:** Kedua panel gunakan `web` guard yang sama

---

## 🆕 FITUR TERBARU TECH STACK — GUNAKAN INI

### PHP 8.5
- **Pipe operator (`|>`)** — Gunakan untuk data pipeline di Service layer, hindari nesting:
  ```php
  $result = $value |> fn($v) => round($v, 2) |> fn($v) => rtrim(rtrim($v, '0'), '.');
  ```
- **`array_first()` / `array_last()`** — Ganti `reset()` / `end()` yang tidak ekspresif
- **`clone $obj with ['prop' => $val]`** — Clone value object dengan override property inline
- **`new MyClass()->method()`** — Instantiasi + method call tanpa parentheses extra

### Laravel 13
- **`#[Attribute]` di Model** — Ganti property declaration dengan attribute PHP:
  ```php
  // BARU — gunakan ini
  #[TableName('daily_inputs')]
  #[Fillable('numerator', 'denominator', 'date')]
  class DailyInput extends Model {}
  ```
- **`Cache::touch($key, $ttl)`** — Extend TTL cache tanpa fetch ulang value (berguna untuk dashboard cache yang masih valid tapi perlu diperpanjang)
- **Contextual Attributes DI** — Inject dependency langsung via attribute di constructor:
  ```php
  public function __construct(
      #[Config('app.grace_period_days')] protected int $gracePeriod,
      #[Auth('web')] protected Guard $auth,
  ) {}
  ```

### Filament v5
- **Callout component** — Tampilkan pesan penting/warning di dalam form:
  ```php
  Callout::make()->body('Grace period berakhir besok. Input akan dikunci.')->warning()
  ```
- **Stacked Table Rows** — Aktifkan untuk tampilan mobile `pengisi_data_unit`
- **Deferred Filters di Chart Widgets** — Filter tidak langsung trigger reload — gunakan untuk widget dashboard yang berat
- **Unified Schema** — Form dan Infolist bisa dicampur dalam satu `Schema` object, method signature: `form(Schema $schema)` bukan `form(Form $form)`

### Livewire v4
- **`wire:show`** — Toggle visibility TANPA re-render (DOM tetap ada, hanya hide):
  ```blade
  <div wire:show="$isLoading">Memproses...</div>
  ```
  Berbeda dengan `wire:if` yang destroy/recreate DOM.
- **`@island`** — Isolasi bagian komponen untuk non-blocking poll/lazy load:
  ```blade
  @island
      <livewire:widget-heavy-chart />
  @endisland
  ```
- **`data-[loading]` Tailwind classes** — Loading state tanpa JS manual:
  ```blade
  <button wire:click="save" data-[loading]:opacity-50 data-[loading]:cursor-wait>
      Simpan
  </button>
  ```
- **Single-file components** — `php artisan make:livewire` sekarang default ke `.blade.php` tunggal (HTML + PHP dalam satu file)
- **`wire:ref`** — Target child component spesifik untuk dispatch event

### Tailwind CSS v4
- **TIDAK ADA `tailwind.config.js`** — Config pindah ke CSS via `@theme`:
  ```css
  @import "tailwindcss";
  @theme {
      --color-primary-500: oklch(0.6 0.2 260);
      --font-sans: 'Inter', sans-serif;
  }
  ```
- **`@utility`** — Define custom utility di CSS:
  ```css
  @utility card-hover {
      @apply transition-shadow hover:shadow-md;
  }
  ```
- **`@variant`** — Custom variant langsung di CSS
- **Content detection otomatis** — Tidak perlu konfigurasi `content` paths
- **OKLCH colors** — Palette warna baru, lebih perceptually-uniform

### PostgreSQL 18
- **Virtual Generated Columns** — Nilai dihitung on-demand, tidak disimpan ke disk (cocok untuk kolom kalkulasi yang derivatif):
  ```sql
  ALTER TABLE indicators ADD COLUMN is_achieved boolean
      GENERATED ALWAYS AS (achievement >= target) VIRTUAL;
  ```
- **Enhanced MERGE** — Lebih efisien untuk upsert, gunakan sebagai alternatif `firstOrCreate` + `catch(UniqueConstraintViolationException)`:
  ```sql
  MERGE INTO daily_inputs USING ...
  ```
- **AIO (Async I/O)** — Performa 2-3x lebih baik untuk read-heavy — otomatis aktif, tidak perlu kode tambahan

### Spatie Laravel Permission v7
- **⚠️ Versi di CLAUDE.md lama adalah v6 — sudah upgrade ke v7**
- Method chaining: `givePermissionTo()`, `assignRole()`, `syncRoles()` kini return `static` — bisa chain
- `setPermissionsTeamId()` parameter kini typed: `int|string|Model|null`
- Context7 ID lama (`/websites/spatie_be_laravel-permission_v6`) — update ke v7 jika ada

### Yang TIDAK Digunakan di SIMUTU
| Fitur | Alasan Tidak Dipakai |
|-------|----------------------|
| Reverb Database Driver | Tidak ada WebSocket/real-time di SIMUTU |
| Passkey Authentication | RS menggunakan auth tradisional username+password |
| Laravel AI SDK | Bukan aplikasi AI |
| Laravel Vector Search | Tidak ada semantic search |
| Teams Starter Kit | SIMUTU pakai custom RBAC Spatie |
| UUIDv7 | SIMUTU pakai integer PK |

---

## 👥 ROLE PENGGUNA

| Role Spatie | Persona | Akses |
|-------------|---------|-------|
| `admin` | Admin / Komite Mutu | God-mode — semua fitur |
| `pengisi_data_unit` | Petugas Operasional (Mobile) | Input harian, kalender, backfill |
| `penanggungjawab_unit` | Manajer / Ka. Ruangan (Desktop) | Laporan, PDSA, Figura Mutu |
| `manajemen` | Direktur / Manajemen | Read-only + export RS |

---

## ⚙️ BUSINESS RULES KRITIS

- Input data: **harian** (N + D per hari). Capaian bulanan = `SUM(N where D>0) / SUM(D where D>0) × 100`
- **N=0, D=0 diizinkan** — artinya "tidak ada pasien hari itu", dikecualikan dari kalkulasi
- **N > D → diblokir** di 3 layer: Livewire (UX) + FormRequest (security) + DB CHECK (safety net)
- Tidak bisa input tanggal masa depan
- Grace period: **5 hari** setelah akhir bulan (baca dari `settings.grace_period_days` — jangan hardcode)
- Setelah H+5: terkunci otomatis pukul 00:05 — hanya Admin yang bisa buka
- Status capaian: binary — Tercapai / Tidak Tercapai
- `target_type`: `maximize` (≥ target = Tercapai) | `minimize` (≤ target = Tercapai)
- Session timeout: 2 jam | Login rate limit: 5x gagal = lock 10 menit
- Presisi: `round($val, 2)` + strip trailing zeros → `87.55%`, `100%`, `0%`

---

## 🏗️ ATURAN ARSITEKTUR (ADR-008)

1. **SSOT:** Semua kalkulasi capaian **HANYA** di `app/Services/LaporanService.php`
2. **Thin Controller:** Logic bisnis di Service, bukan di Filament Page/Controller
3. **Cache invalidation:** HANYA via `DailyInputObserver` → Event → Listener — tidak ada `Cache::forget()` di tempat lain
4. **Auth:** SELALU `Auth::attempt()`, `Auth::user()` — JANGAN `Hash::check()` langsung (ADR-017)
5. **Export:** Job wajib catat record ke tabel `exports` (ADR-018). `buildUnitData()`/`buildRsData()` HANYA di `LaporanService`, bukan di Job. Download via `/exports/{id}/download` (auth + ownership), bukan route lama `/export/download`
6. **TTD Dokumen:** Sign SETELAH export, di Export History — bukan di modal export. Sequential dua pihak untuk laporan unit (ADR-018). Auto-assign signer via `SignatureRole::forExportType()` di `ExportLaporanPdfJob`
7. **BookIndicator:** WAJIB `extends Pivot` — bukan `extends Model`
8. **WA Notifikasi:** Selalu via `WaNotificationService::dispatchForUnit($unitId, $event, $vars)` — JANGAN call Fonnte langsung. Rule + template di tabel `wa_notification_rules` + `wa_templates`. Job: `SendWaMessageJob` (tries=3, backoff [10,60,300]). Scheduled check: `CheckWaScheduleJob` dailyAt 08:00
9. **Audit Log:** Setiap Model penting WAJIB implement `tapActivity()` dengan `subject_label` agar tampil readable di `AuditLogResource`. Channel taxonomy: `model` (CRUD), `auth` (login), `system` (job/scheduled). Pruning 365 hari via `Schedule::command('activitylog:clean')->monthly()`
10. **Stuck Export Recovery:** `CleanupExpiredExportsJob` (dailyAt 02:00) handle DUA case: (a) `expires_at < now()` → set expired + hapus file, (b) `status='processing'` + `created_at < now()-30min` → set failed + notif user. Jangan tambah cleanup logic di tempat lain
11. **Custom Page form input:** WAJIB pasang dirty state guard pakai pattern `InputHarian` (PHP `$isDirty` + JS `livewire:navigate` listener). Resource Create/Edit otomatis ter-cover oleh panel `unsavedChangesAlerts()`

---

## 📚 DOKUMEN REFERENSI

| Dokumen | Path |
|---------|------|
| PRD lengkap | `docs/prd.md` |
| ERD v1.20 | `docs/erd/erd.md` + `docs/erd/schema.dbml` |
| RBAC Matrix | `docs/ops/rbac.md` |
| Operations & Docker | `docs/ops/operations.md` |
| Tech Stack Detail | `docs/ops/tech-stack.md` |
| Eloquent Standards | `docs/engineering/ELOQUENT_STANDARDS.md` |
| Service Standards | `docs/engineering/SERVICE_STANDARDS.md` |
| System Architecture | `docs/architecture/system-architecture.md` |
| User Flow | `docs/architecture/user-flow.md` |
| ADR-001: Dashboard Admin | `docs/adr/001-dashboard-admin-design-decisions.md` |
| ADR-002: Queue vs Sync | `docs/adr/002-queue-vs-synchronous-operations.md` |
| ADR-003: UX Principles | `docs/adr/003-ux-principles-decisions.md` |
| ADR-004: Input Harian | `docs/adr/004-input-data-harian-vs-bulanan.md` |
| ADR-005: No REST API | `docs/adr/005-no-rest-api-filament-server-side.md` |
| ADR-006: File Storage Local | `docs/adr/006-file-storage-local.md` (menggantikan R2, dibatalkan) |
| ADR-007: PostgreSQL | `docs/adr/007-mysql-vs-postgresql.md` |
| ADR-008: SE Principles ⚠️ BACA SEBELUM CODING | `docs/adr/008-software-engineering-principles.md` |
| ADR-009: Period Context | `docs/adr/009-global-period-context-admin-analytics.md` |
| ADR-010: Security Baseline | `docs/adr/010-security-baseline.md` |
| ADR-011: Input N=0 D=0 | `docs/adr/011-no-activity-input-zero-zero.md` |
| ADR-012: PDSA Triwulan | `docs/adr/012-pdsa-tindak-lanjut-capaian.md` |
| ADR-013: Unit RS Interface | `docs/adr/013-unit-rs-mobile-desktop-interfaces.md` |
| ADR-014: Indicator Categories | `docs/adr/014-indicator-categories-hierarchy.md` |
| ADR-015: RBAC & Single Portal | `docs/adr/015-enterprise-rbac-security-ui.md` |
| ADR-016: PDF Export Gotenberg | `docs/adr/016-pdf-export-driver-gotenberg.md` |
| ADR-017: Auth Extensibility ⚠️ BACA SEBELUM CODING AUTH | `docs/adr/017-auth-extensibility-baseline.md` |
| ADR-018: Export History & Signing Flow ⚠️ BACA SEBELUM CODING EXPORT/TTD | `docs/adr/018-export-history-signing-flow.md` |
| ADR-019: Notification Bell Strategy ⚠️ BACA SEBELUM CODING NOTIFIKASI | `docs/adr/019-notification-bell-strategy.md` |
| ADR-020: Error Handling Strategy ⚠️ BACA SEBELUM CODING JOB/EXCEPTION | `docs/adr/020-error-handling-strategy.md` |
| ADR-021: Performance Audit ⚠️ BACA SEBELUM OPTIMASI QUERY/CACHE | `docs/adr/021-performance-audit.md` |
| ADR-022: Submission Period Lifecycle Integrity ⚠️ BACA SEBELUM UBAH LOGIKA PERIODE/ONBOARDING UNIT | `docs/adr/022-submission-period-lifecycle-integrity.md` |

---

## 📝 CATATAN IMPLEMENTASI

### 2026-06-16 — Auth Hardening Sprint 2
- `UserResource`: `ResetPasswordAction` + `ForcePasswordChangeAction` via `AuthLockService::resetPassword()`, WA via `dispatchDirect()`. ChangePassword Page di `/admin/change-password` + `/unit/change-password` — flow temp password tidak minta current, force-change minta `current_password:web`. Tests: `UserResourceResetTest`, `ChangePasswordTest`.

### 2026-06-18 — Admin/Mutu Alignment
- Y-axis grafik: web UI = adaptif (zoomed), laporan ekspor = mulai dari 0.
- Label role `penanggungjawab_unit` = "Penanggung Jawab Mutu Unit" / "PJ Mutu Unit".
- Excel laporan: tidak ada breakdown per unit (`LaporanDataSheet.php`).

### 2026-06-19 — Bug Fixes & Audit Logging
- `IndicatorResource.options()`: pakai closure `Get $get` agar opsi baru dari `createOptionForm` lolos validasi Filament.
- Audit trail `Book`/`BookIndicator`/`IndicatorUnitMapping`: `tapActivity()` untuk 5 event (`activated`, `archived`, `copied`, `indicator_added`, `indicator_removed`). `AuditLogResource` label Indonesia + badge warna.

### 2026-06-21 — Trust Chain Sprint
- `exports.data_hash`: SHA-256 di `ExportLaporanPdfJob` via `LaporanService::buildCanonicalReportData()` + `computeReportHash()`.
- `App\Livewire\Admin\PeriodTimeline`: timeline event per periode, modal di MonitoringPengisian. Pakai PHP Collection (bukan PostgreSQL JSON operators).
- Draft autosave InputHarian: Alpine.js `inputHarianDraft()`, key `simutu_draft_inputharian_{userId}`, clear on `input-harian-saved`.
- Reopen Governance: `confirmUnlock()`, wajib alasan + password, simpan ke `SubmissionPeriod.open_reason` + activity log + WA `PeriodReopened`.
- `WaEventType::mode()`: `scheduled`/`manual`/`automatic`. Cek `WaEventTypeTest`.

---

## 🚫 ATURAN PENULISAN TEKS UI & TEMPLATE

- **JANGAN gunakan em dash (`—`, `&mdash;`, `—`)** di teks UI, label, header tabel, PDF template, Blade view, atau string apapun yang ditampilkan ke pengguna. Gunakan titik dua, koma, atau tulis ulang kalimatnya. Pengguna adalah staf RS non-teknis dan em dash tidak natural dalam bahasa Indonesia.

---

## ✅ ATURAN KONTRIBUSI

**SETIAP KALI** menambah fitur, model, resource, atau modul baru — WAJIB:
1. **Update `CLAUDE.md`** — catat apa yang dibuat dan cara kerjanya
2. **Buat ADR** di `docs/adr/` untuk keputusan arsitektur penting
3. **Query Context7** sebelum implementasi library apapun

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

### 2026-06-22 — Kamus Document Composer
- Guard double-publish: blokir saat ada export status `processing`/`rendering` untuk buku yang sama. Kamus Unit: hanya unit aktif dengan mapping aktif, route `/{unitId}`. `ExportKamusPdfJob::failed()` pesan spesifik per error type (PDF server/storage/timeout).

### 2026-06-25 — Kamus RS PDF
- Kategori INM/IMP-RS/IMP-Unit: tanpa box border, rata kiri. Hierarki indent: indikator normal +20px, unit title +20px, indikator unit +40px (templates: `kamus-rs-indicator.blade.php`, `kamus-rs-imp-unit-section.blade.php`, `kamus-rs-pdf.blade.php`, dll).

### 2026-06-26 — Figura Mutu PDF
- Font: Times New Roman + Tinos fallback (konsisten di Gotenberg). Kop surat: flex row center, logo kiri 90px + teks RS kanan, tanpa divider, tanpa footer. Judul 22px, `text-wrap: balance`. Tipografi tabel: judul 16px bold, header 14px, kategori 15px, standar 18px/900. Frame double border dihapus.

### 2026-06-29 — Fonnte Token Runtime Config
- Token & webhook secret pindah ke `settings` (`fonnte_token`, `fonnte_webhook_secret`), dibaca via `FonnteApiService::token()` / `::webhookSecret()` (Setting::get + fallback config). JANGAN baca `config('services.fonnte.*')` langsung di app code, dan JANGAN hydrate config saat boot (Horizon long-running akan beku).
- Ganti token via `WaConnectionService::switchToken()` (aksi "Hubungkan WhatsApp" di SystemSettings): validasi token ke Fonnte, generate secret baru, daftar webhook, baru simpan settings. Atomic, tidak ada state setengah jadi. Rotasi secret membuat webhook akun lama otomatis 403.
- Webhook `device()` menolak event dari nomor yang tidak cocok dengan nomor aktif (Redis `wa:device:number`), kecuali bootstrap.

### 2026-07-01 — Docker Compose Asset Compilation Config
- Mengatur `user: "1000:1000"`, `restart: "no"`, dan `profiles: [dev]` pada service `node` di `docker-compose.yml` agar kontainer node tidak otomatis start saat `docker compose up`, melacak build di level owner user host, dan mencegah hot module (`public/hot`) terbuat secara otomatis.

### 2026-07-01 — app/Jobs Optimization & Fixes
- **LockSubmissionPeriodsJob**: Memperbaiki bug kritis pergeseran offset dengan mengganti `chunk()` menjadi `chunkById()`, serta mengeliminasi N+1 database queries dengan memuat unit users sekaligus (bulk) dan melakukan grouping di memori PHP.
- **GenerateAtlRecordsJob & GeneratePdsaRecordsJob**: Mengeliminasi inefisiensi N+1 query loop saat notifikasi unit manager dengan melakukan query bulk `whereIn` untuk manager dan melakukan grouping di PHP.
- **ExportKamusPdfJob & ExportLaporanPdfJob**: Mencegah duplikasi pengiriman notifikasi ke manajer/penanda tangan saat job mengalami retry via queue worker, dengan mengecek attribute `wasRecentlyCreated` pada record slot tanda tangan.
- **ExpireRevisionRequestsJob & ReleaseHeldWaMessages**: Meningkatkan efisiensi memori (mencegah OOM) dengan memproses record secara batch menggunakan `chunkById(100)` daripada `get()` sekaligus.
- **RenderSignedPdfJob**: Memperbaiki penanganan lock collision menggunakan `$this->release(20)` dan menambahkan penanganan null safety untuk `$export->user` di callback `failed()`.
- **PollFonnteDevice**: Memperbaiki silent connection failures dengan menangkap exceptions, memutus status device di Redis, dan memicu status open pada circuit breaker.


### 2026-07-02 - UX Writing Skill dan Microcopy
- Skill `ux-writing` terpasang di `.agents/skills/ux-writing` lewat `npx skills add github.com/slb2248/ai-ux-skills/tree/main/skills/ux-writing --skill ux-writing`.
- Microcopy awal dirapikan pada auth, halaman error, input harian, PDSA, dan ATL: pesan dibuat lebih spesifik, tombol aksi memakai kata kerja, istilah UI unit memakai Pembilang/Penyebut.

### 2026-07-02 - Bugfix: Undefined Variable $pdsaRecord in Admin Laporan Unit
- Memperbaiki error `Undefined variable $pdsaRecord` pada Halaman Laporan Unit Admin (`filament/admin/pages/laporan-unit.blade.php`) di mana variabel yang benar dipass oleh controller adalah `$pdsaRecordId`.
- Menambahkan test suite `tests/Feature/Admin/LaporanUnitAdminTest.php` untuk memvalidasi render halaman Laporan Unit di panel Admin pada periode triwulan dengan capaian "Tidak Tercapai" (yang sebelumnya lolos test karena tidak ada coverage pengujian render halaman Laporan Unit Admin dengan status capaian tidak terpenuhi).

### 2026-07-03 - Dashboard Unit: Skip untuk Pengisi Data
- `App\Filament\Unit\Pages\Dashboard`: role `pengisi_data_unit` di-redirect otomatis (`mount()`) ke Input Harian dan disembunyikan dari navigasi (`shouldRegisterNavigation()`), karena kalender/status periode/deadline hint di Dashboard duplikat dengan yang sudah ada di halaman Input Harian. Dashboard tetap tampil penuh untuk `penanggungjawab_unit` (summary capaian, PDSA, ATL, TTD via `DashboardHeroWidget::refreshManagerData()`).
- Test `test_unit_operator_can_access_unit_panel` di `AuthTest.php` diupdate: assert redirect `/unit` → `/unit/input-harian`, bukan `assertOk()`.

### 2026-07-03 - Prod Safety: Blokir Perintah Destruktif Database
- `AppServiceProvider::boot()`: tambah `DB::prohibitDestructiveCommands()` di blok `if ($this->app->isProduction())`, sejajar dengan `KeyGenerateCommand::prohibit()` dan `CacheClearCommand::prohibit()` yang sudah ada.
- Menutup celah: `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `db:wipe` sebelumnya bisa jalan di production kalau dipanggil dengan `--force` (flag itu bypass prompt konfirmasi `ConfirmableTrait`, TAPI tidak bypass `isProhibited()` check yang baru ditambahkan ini — command langsung `Command::FAILURE` sebelum sempat menyentuh DB).
- Tidak menyentuh `migrate` biasa (apply migration baru) atau `db:seed` tanpa `--class` khusus — hanya perintah yang schema-destructive.

### 2026-07-06 - Submission Period Lifecycle Integrity (ADR-022)
- `SubmissionPeriodService::ensureForUnit()`/`::ensureForBook()` jadi SSOT pembuatan `SubmissionPeriod` bulan berjalan. `SyncSubmissionPeriods` (job harian 00:01) di-refactor untuk memanggil service ini, bukan duplikasi `firstOrCreate`.
- Trigger event-based: `IndicatorUnitMappingObserver::saved()` memanggil `ensureForUnit()` saat mapping dibuat (menutup jeda ~24 jam sebelum job harian jalan); `BookResource::activateBook()` memanggil `ensureForBook()` saat buku diaktifkan. Job harian tetap jadi safety net untuk pergantian bulan dan mapping via seeder/raw SQL.
- Hard-block: `CreateUnit` membuat unit baru `is_active=false` secara default; `EditUnit::toggleActive` menolak mengaktifkan unit yang belum punya indikator (`Unit::hasActiveIndicators()`), arahkan ke Pemetaan Matrix. Unit aktif tanpa indikator (mis. mapping diarsipkan belakangan) tertangkap di `AdminHome::triageItems()` prioritas 3 (`Unit::scopeActiveWithoutIndicators()`).
- `InputHarian` membedakan pesan "unit belum punya indikator" (netral, tanpa tombol) vs "periode terkunci sah" (tombol "Ajukan Buka Periode" tetap ada) — sebelumnya keduanya fail-closed ke pesan "terkunci" yang sama dan tombol reopen jadi dead-end untuk periode yang tidak pernah ada.
- Dampak ke test: mapping ke buku aktif kini otomatis membuat `SubmissionPeriod`, jadi test yang butuh state periode spesifik pakai `SubmissionPeriod::updateOrCreate()` pada kunci alami (`book_id`, `unit_id`, `period_month`, `period_year`), bukan `create()` langsung.

### 2026-07-07 - Fix: Deeplink WA Input Harian Abaikan Konteks Unit
- `InputHarian::mount()` (`app/Filament/Unit/Pages/InputHarian.php`) sebelumnya selalu default ke unit pertama milik user secara alfabetis, tanpa cara menargetkan unit tertentu dari URL. User yang punya lebih dari satu unit (fitur nyata via `User::units()` BelongsToMany + admin bisa assign multi-unit) yang klik deeplink WA soal unit tertentu bisa diam-diam mendarat di unit yang salah.
- Fix: tambah `#[Url(as: 'unit_id', except: '')] public ?int $urlUnitId` di `InputHarian`, meniru pola yang sudah ada di `RiwayatHarian`. `mount()` pakai `urlUnitId` kalau valid milik user, fallback ke default alfabetis kalau tidak ada/tidak valid (mencegah user pilih unit yang bukan miliknya lewat URL yang dimanipulasi).
- Semua pembangun deeplink Input Harian sekarang sertakan `unit_id`: `ValidationService::finalizeValidation()`, `RevisionRequestObserver::handleApproved()`, `RevisionRequestResource` action "Buka Periode".

### 2026-07-13 - Halaman Profil: Navigasi Panel & Ganti Kata Sandi
- **`->profile(EditProfile::class)` default `isSimple: true`** (lihat `HasAuth::profile()`), artinya halaman profil dirender dengan layout simple ala halaman login: tanpa sidebar, tanpa topbar. Efek samping yang mudah terlewat: view `filament-panels::components.page.simple` **tidak pernah merender header actions**, jadi `getHeaderActions()` di halaman profil adalah dead code yang gagal senyap. Kedua panel kini memanggil `->profile(EditProfile::class, isSimple: false)`.
- Tombol keluar halaman ada di **header** ("Kembali ke Beranda"), bukan di dasar form. Tombol batal di dasar form panjang tidak berguna: user yang mau batal tidak akan menggulir sampai bawah untuk menemukannya.
- **Ganti kata sandi TIDAK ada di halaman Profil.** `EditProfile` sengaja tidak memanggil `getPasswordFormComponent()`, karena Filament juga tidak mewajibkan `getCurrentPasswordFormComponent()` — akibatnya kata sandi bisa diganti tanpa verifikasi kata sandi lama (celah session hijack). Satu-satunya jalur ganti kata sandi adalah Page `ChangePassword` yang meminta `current_password:web` (ADR-017). Section "Keamanan Akun" di Profil hanya berisi tautan ke sana. Dijaga test `EditProfilePageTest::test_profile_page_cannot_change_password` yang menyerang lewat state Livewire, bukan lewat UI.

### 2026-07-13 - Semantik Target Minimize & Lifecycle Notifikasi
- **Masalah:** user melaporkan indikator IDO (target `≤ 2%`) tampil "capaian 100%, Tidak Tercapai" dan bingung harus mengisi berapa. Semantik minimize ternyata hanya pernah dikomunikasikan lewat glyph `≤`; kata "Minimalkan" cuma ada di form Indicator yang admin-only, dan Kamus yang dibaca unit menampilkan `Target Pencapaian: 2%` tanpa operator sama sekali.
- **`TargetType` jadi SSOT bahasa target.** Method baru: `targetPhrase()` ("maksimal 2%" / "minimal 85%"), `directionLabel()` ("Makin kecil makin baik"), `directionArrow()`, `targetLabel()` ("≤ 2%"), `explain()` ("2% masih di bawah batas maksimal 2%"), `explainWithFraction()` ("2 dari 100 = 2% ..."), `fromSnapshot()`, `formatValue()`. **JANGAN** merakit string `≥ 85%` atau membandingkan `$targetType === 'minimize'` manual lagi.
- **`Indicator::targetType()` / `targetDisplay()` / `targetLabel()`** sebagai accessor. **`target_type` sengaja TIDAK di-cast ke enum** karena ada 8 tempat (MappingMatrixPage, 2 RelationManager, MonitoringPengisian, seeder) yang masih membandingkan kolom mentah sebagai string; cast akan membuatnya diam-diam selalu `false`.
- **InputHarian:** target ditampilkan sebagai kalimat ("Target: maksimal 2%" + "↓ Makin kecil makin baik"), label N/D memakai definisi numerator/denominator dari Kamus, dan modal konfirmasi menampilkan kalimat penjelas aritmatikanya sebelum simpan. Target kini dibaca dari **snapshot `book_indicator`** (sama dengan `LaporanService`), bukan dari tabel `indicators` live.
- **JANGAN tambah live preview / perhitungan reaktif saat mengetik di InputHarian** (Livewire roundtrip maupun Alpine). Ditolak eksplisit: latensi roundtrip tidak konsisten dan bikin bug timing-dependent yang sulit direproduksi. `wire:model.live.debounce.500ms` pada field N/D dibiarkan apa adanya. Feedback disampaikan di titik yang memang sudah roundtrip: modal konfirmasi dan setelah simpan.
- **Notifikasi lonceng:** setiap tombol aksi `sendToDatabase` WAJIB `->markAsRead()`, kalau tidak notifikasi tidak pernah hilang walau tugasnya sudah dikerjakan (lihat ADR-019 addendum). Dijaga test `NotificationMarkAsReadTest`. Pruning `model:prune` pada `DatabaseNotification` **tidak pernah jalan** (bukan `Prunable`), diganti `app:prune-notifications --days=90` yang hanya menghapus notifikasi **sudah terbaca**.
