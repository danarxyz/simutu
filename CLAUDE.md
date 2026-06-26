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
| Signed URL R2 | `Storage::disk('r2')->temporaryUrl($path, now()->addMinutes(5))` |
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
**Roles:** `admin`, `direktur`

| Role | Akses | Fitur |
|------|-------|-------|
| `admin` | Full CRUD | Kelola Unit, User, Indikator, Buku Tahunan, Pemetaan, Monitoring, Audit Log, Settings |
| `direktur` | View-only | Baca laporan RS, dashboard RS, export PDF/Excel RS — **TIDAK bisa** create/update/delete apapun |

**Resources & Pages:** Unit, User, Indicator, Book (Buku Tahunan), MappingMatrix, MonitoringPengisian, BaseLaporanRs (INM / IMP-RS / IMP-Unit), ExportHistory, AntrianTtd, FiguraMutu, AuditLogResource, RevisionRequests, WaTemplate, WaNotificationRule, WaNotificationLog, SignatureRole, Settings

**Authorization:**
- `canAccessPanel()` → `hasAnyRole(['admin', 'direktur'])`
- `canAccess()` per Resource → admin allow all, direktur deny create/update/delete/custom actions

#### `/unit` Panel
**Roles:** `unit_operator`, `unit_manager`

| Role | Akses | Fitur |
|------|-------|-------|
| `unit_operator` | Input harian | Dashboard Unit, Input Data, Kalender, Backfill, Laporan Unit (read-only), Kamus Indikator (read) |
| `unit_manager` | Unit + planning | Dashboard Unit, Laporan Unit, Kamus Indikator (read), PDSA (create/edit), Figura Mutu, Tren Unit |

**Resources & Pages Shared:** Dashboard Unit, LaporanUnit, ExportHistory, AntrianTtd, AuditLogResource (read-only)  
**Operator Only:** InputHarian (Filament Page custom dengan dirty state guard manual), RiwayatHarian, RevisionRequestResource  
**Manager Only:** PdsaRecordResource, AtlRecordResource, FiguraMutu

**Authorization:**
- `canAccessPanel()` → `hasAnyRole(['unit_operator', 'unit_manager'])`
- `canAccess()` per Resource → conditional on role
- **Global Scope:** Semua query otomatis filtered `WHERE unit_id IN (auth()->user()->units())` via `UnitScope`

### Login Flow

**Single Login Page** (`/login`) → post-auth redirect berdasarkan role:
- `admin` / `direktur` → `/admin`
- `unit_operator` / `unit_manager` → `/unit`

**Implementation:** Custom `LoginResponse` class yang cek role dan redirect ke panel yang tepat.

### Implementasi Checklist — ✅ SELESAI

- [x] `app/Providers/Filament/UnitPanelProvider.php` — multi-panel sudah live
- [x] Resources organized: `Admin/Resources/*` dan `Unit/Resources/*`
- [x] `User::canAccessPanel(Panel $panel)` override per role
- [x] Direktur readonly enforcement via `canCreate`/`canEdit`/`canDelete` per Resource + `ManajemenReadonly` concern
- [x] Custom `LoginResponse` dengan redirect logic
- [x] `unsavedChangesAlerts()` aktif di kedua panel
- [x] Bug Fixes E2E: Enforced form validation, toast feedback, scheduler stuck export recovery, Carbon addDays TypeError fix, empty cells tooltips, filter persistence, clean URL query parameters, dashboard deadline context, and table footer summary row.
- [x] UI/UX Fix: Changed the report export ActionGroup color from `gray` to `primary` (theme color) and removed the `gray` color from child actions to prevent the button from looking disabled.
- [x] UI/UX Theme Customization: Configured sidebar navigation menu items to use a soft orange background (`var(--color-brand-100)`) on hover and solid brand orange (`#F3900F` / `var(--color-brand-500)`) with white text/icon/bullets when active. Added to both admin and unit custom CSS files. *Perbaikan: Menyelaraskan nilai OKLCH `--color-brand-*` agar menggunakan hue `63.055` agar persis sama dengan warna primary `#F3900F` yang di-generate dinamis oleh Filament (sebelumnya menggunakan hue `55` yang cenderung lebih kemerahan).*
- [x] UI/UX & Validation Fix (User Management): Fixed 5 remaining items on user management: disabled autocomplete and changed placeholder for `jabatan_ttd` field, customized breadcrumbs for Create/Edit/View User pages, implemented real-time password confirmation validation, restricted NIP text field client-side using Alpine.js (blocking typing more than 10 digits/non-digits), and disabled HTML5 native validation globally (using a `novalidate` layout injection).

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
- **Stacked Table Rows** — Aktifkan untuk tampilan mobile `unit_operator`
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
| `unit_operator` | Petugas Operasional (Mobile) | Input harian, kalender, backfill |
| `unit_manager` | Manajer / Ka. Ruangan (Desktop) | Laporan, PDSA, Figura Mutu |
| `direktur` | Direktur / Manajemen | Read-only + export RS |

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
| ERD v1.13 | `docs/erd/erd.md` + `docs/erd/schema.dbml` |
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
| ADR-006: File Storage R2 | `docs/adr/006-file-storage-cloudflare-r2.md` |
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

---

## 📝 CATATAN IMPLEMENTASI

### 2026-06-16 — Auth Hardening Sprint 2
- `UserResource` memiliki route `view` dan header actions `ResetPasswordAction` + `ForcePasswordChangeAction` untuk admin. Reset memakai `AuthLockService::resetPassword()` dan mengirim password sementara via `WaNotificationService::dispatchDirect()` bila nomor WA tersedia.
- Forced password change tersedia sebagai Filament Page `App\Filament\Pages\Auth\ChangePassword` di `/admin/change-password` dan `/unit/change-password`. Flow password sementara tidak meminta password saat ini, tetapi menolak reuse password sementara; flow force-change meminta `current_password:web`.
- Tests: `tests/Feature/Resources/UserResourceResetTest.php` dan `tests/Feature/Auth/ChangePasswordTest.php`.

### 2026-06-18 — Admin/Mutu Alignment & Adjustments
- Skala Y grafik tren pada **web UI** tetap menggunakan skala adaptif (zoomed) agar visualisasi data di layar lebih presisi (reverted `laporan-rs.blade.php`).
- Sumbu Y grafik tren pada **laporan ekspor** (PDF [laporan-unit-pdf.blade.php](file:///home/danar/simutu/resources/views/exports/laporan-unit-pdf.blade.php) & Excel [LaporanTrendSheet.php](file:///home/danar/simutu/app/Exports/Sheets/LaporanTrendSheet.php)) diatur agar selalu dimulai dari `0` (nol).
- Penamaan role `penanggungjawab_unit` di level teks UI diubah dari "Manajer Unit" / "Manajer" menjadi "Penanggung Jawab Mutu Unit" (atau "PJ Mutu Unit") di semua file resource (seperti `UserResource.php`, `WaNotificationRuleResource.php`, `UnitResource.php`, dan `Login.php`).
- Breakdown unit kerja di bawah baris indikator utama pada ekspor Excel (`LaporanDataSheet.php`) telah dihapus (sehingga laporan Excel tidak memiliki breakdown per unit, hanya menampilkan data rekapitulasi utama saja).

### 2026-06-19 — Bug Fix: Validasi Penanggung Jawab Baru
- Memperbaiki bug validasi pada field `penanggung_jawab` di form `IndicatorResource`. Sebelumnya, opsi baru yang dibuat melalui modal `createOptionForm` gagal divalidasi karena belum tersimpan ke database saat form utama divalidasi.
- Menambahkan closure parameter `Get $get` pada method `options()` untuk mengekstrak data state yang sedang terpilih dan menambahkannya secara dinamis ke array options jika belum ada di database, sehingga lolos validasi Filament.
- Menambahkan test case `test_can_create_indicator_with_dynamically_created_penanggung_jawab` pada `IndicatorResourceTest`.

### 2026-06-19 — Buku Indikator Audit Logging
- Menambahkan audit trail / logging aktivitas untuk `Book` (Buku Tahunan), `BookIndicator` (Indikator Buku), dan `IndicatorUnitMapping`.
- Mendukung logging untuk lima event utama:
  1. **Aktivasi Buku**: Di-trigger saat mengubah status buku menjadi `active` (description `'activated'`). Memperbarui buku aktif lain agar diarsipkan via model Eloquent sehingga memicu log `'archived'` secara individu.
  2. **Arsip Buku**: Di-trigger saat status buku berubah menjadi `archived` (description `'archived'`).
  3. **Copy Buku**: Log manual `'copied'` di-trigger pada action `salinDariBukuSebelumnya` dengan informasi buku asal, jumlah indikator disalin, dan status pemetaan unit.
  4. **Tambah Indikator**: Menambahkan `tapActivity` pada pivot model `BookIndicator` untuk melacak saat indikator ditambahkan ke buku (description `'indicator_added'`).
  5. **Hapus Indikator**: Menghapus indikator dari buku melalui `DetachAction` yang kini di-override menggunakan pemanggilan `delete()` pada model Eloquent pivot `BookIndicator` agar memicu event deleted (description `'indicator_removed'`).
- Memperbarui `AuditLogResource` (Admin) untuk menampilkan label aksi dalam bahasa Indonesia yang sesuai beserta badge warna yang pas untuk `activated`, `archived`, `copied`, `indicator_added`, dan `indicator_removed`.
- Menambahkan feature test `test_book_audit_logging_events` pada `BookResourceTest` untuk memvalidasi kelima event di atas.

### 2026-06-21 — Trust Chain Sprint (docs/superpowers/plans/2026-06-20-trust-chain.md)
- **Task 0: Export Data Hash** — SHA-256 hash digenerate saat PDF laporan dibuat di `ExportLaporanPdfJob`, disimpan ke `exports.data_hash` (immutable: `$export->data_hash ?? $dataHash`). Hash dibangun via `LaporanService::buildCanonicalReportData()` + `computeReportHash()`.
- **Task 1: Period Timeline** — `App\Livewire\Admin\PeriodTimeline` menampilkan kronologi event (lock/unlock/export) per periode. Tombol Timeline di MonitoringPengisian Level 1 membuka modal. PHP-side Collection filtering dipakai (bukan PostgreSQL JSON operators `->>'column'`) karena tidak kompatibel di test environment.
- **Task 2: Draft Autosave** — Alpine.js `inputHarianDraft()` di blade InputHarian menyimpan nilai N/D ke localStorage setiap 15 detik. Key: `simutu_draft_inputharian_{userId}`. Auto-clear saat event `input-harian-saved` diterima. Dispatch event di method saveInput() InputHarian.php.
- **Task 3: Reopen Governance** — Method `confirmUnlock()` baru di MonitoringPengisian. Wajib isi alasan (min 10 karakter) + verifikasi password. Menyimpan ke `SubmissionPeriod.open_reason`, mencatat activity log dengan `change_reason`, mengirim WA `PeriodReopened`. Tombol "Buka" di Level 1 unit rows. Modal reopen terpisah dari modal edit mode admin.
- **Task 4: Integrity UI** — Kolom `data_hash` di Admin dan Unit ExportHistory. Badge hijau untuk laporan dengan hash, badge abu "Tanpa hash" untuk laporan lama. Menggunakan `->state()` (bukan `->formatStateUsing()`) agar null tetap dirender.

### 2026-06-21 — Bug Fix: Undefined method WaEventType::mode()
- Menambahkan method `mode(): string` pada enum `WaEventType` untuk mengelompokkan jenis event WhatsApp menjadi `scheduled` (GracePeriodReminder), `manual` (ManualReminder), dan `automatic` (sisanya). Hal ini memperbaiki error `Call to undefined method App\Enums\WaEventType::mode()` saat me-render tabel resource `WaNotificationRuleResource`.
- Membuat unit test `tests/Unit/Enums/WaEventTypeTest.php` untuk memvalidasi pengelompokan mode pada enum `WaEventType`.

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

## Catatan Implementasi 2026-06-22 — Kamus Document Composer

- Melengkapi guard penerbitan Kamus RS/Unit agar export baru diblokir saat masih ada export kamus untuk buku yang sama dengan status `processing` atau `rendering`.
- Kamus Unit sekarang hanya menawarkan unit aktif yang punya mapping aktif pada buku terkait, memakai route `/{unitId}` saat unit dipilih, dan mencegah indikator unit lain muncul di data kamus unit.
- Tombol lama "Buat PDF Kamus RS" di halaman Informasi Buku dihapus agar penerbitan terpusat lewat Document Composer.
- `ExportKamusPdfJob::failed()` sekarang memberi pesan berbeda untuk PDF server, storage, dan timeout, lalu mengarah ke Riwayat Ekspor buku.
- Verifikasi: `docker compose exec -T app vendor/bin/pint --dirty --format agent`; `docker compose exec -T app php artisan test --compact tests/Feature/KamusComposerCompletionTest.php`; `docker compose exec -T app php artisan test --compact tests/Feature/Pages/KamusRsComposerTest.php`.

### 2026-06-25 — Kamus RS PDF Structure Alignment
- Mengubah layout ekspor PDF Kamus RS dan Kamus Unit agar kategori indikator (INM, IMP-RS, IMP-Unit) tidak menggunakan box border, berlatar belakang polos, dan rata kiri (`text-align: left`).
- Mengatur agar judul indikator beserta tabel profilnya ter-indentasi secara hierarkis (menjorok ke kanan) sehingga kategori di atasnya tampak menjorok ke kiri sebagai parent. Indikator normal bergeser 20px/24px ke kanan, unit title bergeser 20px/24px ke kanan, dan indikator unit bergeser 40px/48px ke kanan.
- View templates yang diubah: [kamus-rs-all-indicators-final.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-rs-all-indicators-final.blade.php), [kamus-rs-indicators-final.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-rs-indicators-final.blade.php), [kamus-rs-indicator.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-rs-indicator.blade.php), [kamus-rs-imp-unit-section.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-rs-imp-unit-section.blade.php), [kamus-rs-imp-units-final.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-rs-imp-units-final.blade.php), [kamus-rs-pdf.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-rs-pdf.blade.php), dan [kamus-unit-pdf.blade.php](file:///home/danar/simutu/resources/views/exports/kamus-unit-pdf.blade.php).

### 2026-06-26 — Figura Mutu Times New Roman Typography & Kop Letterhead Refactor
- Mengubah font utama pada ekspor PDF Figura Mutu menjadi 'Times New Roman' dengan fallback font 'Tinos' dari Google Fonts agar dokumen tampil konsisten di semua sistem operasi dan server Gotenberg.
- Menghapus override font 'Merriweather' pada sub-elemen kop surat, judul, dan nilai standar agar mewarisi jenis font utama yang seragam.
- Menghapus penggunaan em-dash (`&mdash;`) di dalam template PDF Figura Mutu sesuai aturan penulisan teks UI & template, digantikan dengan tanda hubung biasa (`-`) dan tanda koma (`,`).
- Merefaktor kop surat (letterhead) Figura Mutu agar posisinya berada di tengah-tengah (center) halaman secara horizontal menggunakan flex row container:
  - Kolom kiri: Logo resmi RS Prima Medika (lewat `@include('exports.partials.rs-logo')`) dengan ukuran 90px.
  - Kolom kanan: Teks bertumpuk berisi nama rumah sakit "PRIMA MEDIKA HOSPITAL" (Bold, Uppercase, 16pt, Times New Roman) dan tagline "“care with quality and hospitality”" (Bold, Italic, 12pt, Times New Roman).
  - Mengatur jarak horizontal (gap) antara logo dan teks sebesar 0,5 cm secara visual.
  - Menghilangkan garis pembatas horizontal (*divider*) di bawah kop surat `.header` dan menyatukan sisa ruang kosong ke dalam `margin-bottom: 24px` agar jarak vertikal tetap proporsional.
- Menggabungkan informasi tersebut ke dalam judul dokumen utama yang dipusatkan (*centered*): `Figura Indikator Mutu Unit [Nama Unit] Tahun [Tahun]`.
- Mengatur agar judul dokumen secara otomatis terbagi menjadi 2 baris yang seimbang (rata kanan-kiri/sama rata secara baris) menggunakan tag `<br>` pemisah logis di antara jenis dokumen dan unit, serta ditambahkan properti CSS `text-wrap: balance;`.
- Mengatur ukuran font judul utama menjadi `22px` tanpa garis bawah (*underline*) dan dengan line-height `1.4` agar responsif jika judul meluncur panjang pada ukuran kertas A4.
- Menghapus bingkai ganda halaman (*double border frame*) dari elemen `.frame` pada template PDF, serta mengubah padding atas halaman menjadi sangat tipis (`padding-top: 6mm` pada `body` dan `0` pada `.frame`) untuk mendorong posisi kop surat ke atas seperti *header* di MS Word.
- Menghapus bagian kaki halaman (*footer*) secara keseluruhan, baik dari markup HTML maupun definisi gaya CSS.
- Merefaktor dan menskalakan naik tipografi serta kontras warna pada tabel indikator agar memiliki visibilitas tinggi saat dicetak dan dipajang di dinding (dapat dibaca dari jarak ~2 meter):
  - **Teks Judul Indikator (`.col-judul`):** Menggunakan ukuran besar `16px` dengan ketebalan tebal (*font-weight: bold* / 700) dan warna hitam pekat agar terbaca jelas dari jauh.
  - **Header Tabel (`th`):** Ukuran dinaikkan menjadi `14px` (tebal, uppercase, warna hitam pekat).
  - **Kategori (`.col-kat`):** Menggunakan ukuran besar `15px` (tebal, warna hitam pekat `#000` tanpa efek abu-abu) dengan penyesuaian lebar kolom menjadi `110px` agar terbaca jelas dari jauh.
  - **Nilai Target/Standar (`.std-val`):** Menggunakan ukuran besar `18px` (sangat tebal / 900) agar target mutu terlihat menonjol dengan penyesuaian lebar kolom menjadi `120px`.
  - **Nomor (`.col-no`):** Menggunakan ukuran `15px` (tebal, warna `#333`) dengan penyesuaian lebar kolom menjadi `50px`.
  - **Jarak Sel (`td` & `th`):** Padding sel ditambah dari `10px 12px` menjadi `12px 14px` agar teks besar tidak berhimpitan dan tata letak tetap seimbang.
