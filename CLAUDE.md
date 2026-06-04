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

## ✅ ATURAN KONTRIBUSI

**SETIAP KALI** menambah fitur, model, resource, atau modul baru — WAJIB:
1. **Update `CLAUDE.md`** — catat apa yang dibuat dan cara kerjanya
2. **Buat ADR** di `docs/adr/` untuk keputusan arsitektur penting
3. **Query Context7** sebelum implementasi library apapun
