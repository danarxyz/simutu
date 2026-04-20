# 🚀 SIMUTU Development Roadmap
**Project:** Sistem Indikator Mutu — Laravel 13 + Filament v5 + PostgreSQL 18
**Stack:** PHP 8.5 | Laravel 13 | Filament v5 | PostgreSQL 18.3 | Redis 7 | Gotenberg | Cloudflare R2
**Status:** Ready to Implement
**Terakhir diperbarui:** 2026-04-16

> Urutan ini mengikuti dependency chain yang ketat — fase berikutnya tidak boleh dimulai
> sebelum fase sebelumnya selesai kecuali yang ditandai **(paralel OK)**.
> Estimasi total: **25–35 hari kerja** untuk v1 solo.

---

## 🏗️ FASE 1 — Skeleton (1–2 hari)
**Tujuan:** Fondasi infrastruktur. Tidak ada fitur, tapi semua service harus jalan.

| # | Task | Output |
|---|------|--------|
| 1.1 | **Docker Compose init** | Services: `app` (php:8.5-fpm), `webserver` (nginx), `db` (postgres:18), `redis`, `horizon`, `scheduler`, `mailpit`, `gotenberg` |
| 1.2 | **Laravel 13 project init** | `composer create-project laravel/laravel:^13.0 simutu` |
| 1.3 | **Install semua package sekaligus** | `filament/filament:^5.0`, `spatie/laravel-permission:^6.0`, `spatie/laravel-activitylog:^4.0`, `maatwebsite/excel:^4.0`, `spatie/laravel-pdf`, `laravel/horizon:^5.0`, `laravel/telescope --dev` |
| 1.4 | **`.env` setup** | DB, Redis, R2 credentials, `GOTENBERG_URL=http://gotenberg:3000`, mail |
| 1.5 | **Verifikasi** | `docker compose up -d` semua service healthy, Laravel welcome page muncul |

---

## 🗄️ FASE 2 — Database & Models (2–3 hari)
**Tujuan:** ERD v1.13 dituangkan ke migration dan model. Harus benar dari awal — mengubah schema di tengah development mahal.

### 2a. Migrations (urutan sesuai FK dependency)
| # | Migration | Catatan |
|---|-----------|---------|
| 2.1 | `users` | `username` unique, `password` nullable, `auth_provider` default 'local', `signature_path` nullable |
| 2.2 | `units` | `pic_user_id` nullable FK → users |
| 2.3 | `unit_user` | Pivot, unique `(user_id, unit_id)` |
| 2.4 | `indicators` | 21 field + `draft_data` JSON + `target_type` default 'maximize' |
| 2.5 | `books` | `status` enum (draft/active/archived), partial unique index `(year) WHERE status = 'active'` via raw SQL |
| 2.6 | `book_indicators` | unique `(book_id, indicator_id)`, `snapshot_data` JSON NOT NULL |
| 2.7 | `indicator_unit_mappings` | unique `(book_indicator_id, unit_id)` |
| 2.8 | `daily_inputs` | unique `(mapping_id, input_date)`, CHECK `denominator_value >= 0 AND (denominator_value > 0 OR numerator_value = 0)` |
| 2.9 | `submission_periods` | unique `(book_id, unit_id, period_month, period_year)` |
| 2.10 | `pdsa_records` | unique `(mapping_id, trigger_quarter, trigger_year_start)` |
| 2.11 | `atl_records` | unique `(mapping_id, period_month, period_year)` |
| 2.12 | `settings` | key-value, unique `key` |

### 2b. Models
| # | Model | Catatan Kritis |
|---|-------|----------------|
| 2.13 | `User` | `auth_provider`, relasi `units()`, `enteredInputs()` |
| 2.14 | `Unit` | `picUser()` dengan `->withTrashed()` |
| 2.15 | `BookIndicator` | **WAJIB `extends Pivot`** — bukan Model biasa (lihat ERD) |
| 2.16 | `DailyInput` | Accessor `result` (on-the-fly, tidak disimpan ke DB), relasi `enteredBy()` dengan `->withTrashed()` |
| 2.17 | `SubmissionPeriod` | Relasi `openedBy()` dengan `->withTrashed()` |
| 2.18 | Semua model Unit-scoped | Terapkan `UnitScope` ke: `IndicatorUnitMapping`, `SubmissionPeriod`, `DailyInput`, `PdsaRecord`, `AtlRecord` |

### 2c. Observers & Events
| # | Task | Output |
|---|------|--------|
| 2.19 | `DailyInputObserver` | `saved()`/`deleted()` → dispatch `DailyInputChanged` event |
| 2.20 | `InvalidateLaporanCacheListener` | Flush semua cache key terkait `mapping_id` + `unit_id` + `book_id` |
| 2.21 | `UserObserver` | Set null `units.pic_user_id` saat user soft-deleted |
| 2.22 | `UnitObserver` | Block soft-delete jika masih ada mapping aktif |

### 2d. Seeder
| # | Task | Output |
|---|------|--------|
| 2.23 | `SettingsSeeder` | `grace_period_days = 5`, `admin_wa_number = ""` |
| 2.24 | `RolesAndPermissionsSeeder` | 4 role: `admin`, `unit_operator`, `unit_manager`, `direktur` |
| 2.25 | `AdminUserSeeder` | 1 akun admin default untuk login pertama |

---

## 🔐 FASE 3 — Auth & RBAC (1 hari)
**Tujuan:** Semua role bisa login dan diblokir sesuai permission sebelum fitur apapun dibangun.

| # | Task | Output |
|---|------|--------|
| 3.1 | **Filament Auth config** | Login via `username` (bukan email) — sesuai ADR-015 & ADR-017 |
| 3.2 | **Rate limiting** | 5x gagal → lock 10 menit (via Laravel RateLimiter) |
| 3.3 | **Session timeout** | Absolute timeout 120 menit |
| 3.4 | **RBAC middleware** | Proteksi route Filament per role menggunakan Spatie middleware |
| 3.5 | **Test isolasi** | Login sebagai `unit_operator` → tidak bisa akses data unit lain ✅ |

> ⚠️ **ADR-017:** Selalu pakai `Auth::attempt()` dan `Auth::user()` — jangan raw `Hash::check()` terhadap `user->password`. Password nullable untuk SSO-readiness v2.
> ⚠️ **Argon2id:** Cukup set `'driver' => 'argon2id'` di `config/hashing.php` — tidak perlu implementasi manual apapun.

---

## 🧠 FASE 4 — LaporanService (2–3 hari)
**Tujuan:** SSOT kalkulasi. Fase 7 (Dashboard), Fase 8 (Tindak Lanjut), dan Fase 9 (Laporan/Export) semuanya memanggil service ini. Harus ada dan teruji sebelum fase-fase itu dimulai.

| # | Task | Output |
|---|------|--------|
| 4.1 | `getCapaianBulanan(mappingId, tahun, bulan)` | `['total_n', 'total_d', 'capaian_persen', 'status']` + Cache 15 menit |
| 4.2 | `getCapaianBulananUnit(unitId, tahun, bulan)` | Collection per mapping |
| 4.3 | `getCapaianBulananRS(bookId, tahun, bulan)` | AVG capaian semua mapping yang punya data |
| 4.4 | `getAgregatTriwulan(mappingId, tahun, triwulan)` | AVG capaian 3 bulan dalam kuartal — dipakai PDSA trigger & Laporan RS |
| 4.5 | `CalculationStrategy` interface | `RateCalculation` sebagai v1 implementation (Open/Closed Principle — ADR-008) |
| 4.6 | **Unit test semua formula** | N>D diblokir, N=0 D=0 dikecualikan dari SUM, maximize vs minimize, agregat triwulan |

> ⚠️ **Presisi:** `round(..., 2)` lalu strip trailing zeros. Output: `87.55%`, `100%`, `0%` — bukan `100.00%`.

---

## 📋 FASE 5 — Master Data (2–3 hari)
**Tujuan:** Admin bisa setup sistem lengkap sebelum Unit mulai input.

| # | Task | Output |
|---|------|--------|
| 5.1 | **Manajemen Unit** | Filament Resource CRUD + `RestoreAction::make()` + `TrashedFilter::make()` (built-in) — soft delete dengan blokir jika ada mapping aktif |
| 5.2 | **Manajemen User** | CRUD, assign role, hubungkan ke unit (multi-unit), self-service profil (password, nomor WA, tanda tangan) |
| 5.3 | **Kamus Indikator** | Gunakan Filament `Wizard::make([Wizard\Step::make(...)])` built-in — 4 step (21 field), draft recovery via `draft_data` JSON, quick edit target/status |
| 5.4 | **Buku Tahunan** | Buat buku, pilih indikator (snapshot 21 field saat dipilih), status lifecycle draft→active→archived |
| 5.5 | **Pemetaan Indikator→Unit** | Matrix view dengan filter layer, tidak bisa hapus jika sudah ada data input |

---

## ⚙️ FASE 6 — Input Data & Locking (3–4 hari)
**Tujuan:** Jantung sistem. Paling kompleks dari sisi validasi — 3 layer defense (Livewire, FormRequest, DB constraint).

| # | Task | Output |
|---|------|--------|
| 6.1 | **Submission periods Scheduler** | Auto-create tanggal 1 tiap bulan, auto-lock H+5 pukul 00:05, baca `grace_period_days` dari `settings` |
| 6.2 | **Form input harian** (mobile-first) | Validasi N>D realtime (Livewire), `StoreDailyInputRequest` (FormRequest), unique constraint DB |
| 6.3 | **N=0 D=0 handling** | Diizinkan masuk DB, dikecualikan dari kalkulasi SUM — sesuai ADR-011 |
| 6.4 | **Backfill kalender** | Date picker hanya tampilkan tanggal dalam periode terbuka, bukan masa depan |
| 6.5 | **Pengajuan Revisi (Unit)** | Form alasan → kirim ke antrean Kontrol Periode Admin |
| 6.6 | **Kontrol Periode (Admin)** | Approve (unlock) / Reject pengajuan, Rollback Mode untuk edit inline dengan alasan |
| 6.7 | **firstOrCreate race condition** | `catch (UniqueConstraintViolationException \)` — gunakan exception spesifik Laravel 10+, bukan `catch (\Exception \)` generic |

---

## 📊 FASE 7 — Dashboard (2–3 hari) *(paralel OK dengan Fase 6)*
**Tujuan:** Visualisasi data. Memanggil `LaporanService` — Fase 4 wajib selesai.

| # | Task | Output |
|---|------|--------|
| 7.1 | **Dashboard Admin** | 4 KPI cards (Capaian RS, Pengisian Hari Ini, Indikator Bermasalah, Progress Bulan), alert deadline, tren 12 bulan (Chart.js), monitoring grid, ranking top/bottom 3 |
| 7.2 | **Dashboard Unit** | Kalender pengisian sebagai hero CTA, widget tugas evaluasi tertunda (ATL + PDSA pending), indikator perlu perhatian |
| 7.3 | **Livewire optimization** | `#[Lazy]` untuk chart berat, `#[Computed]` untuk data reuse, polling 30s untuk KPI cards |

---

## 🔍 FASE 8 — Monitoring & Tindak Lanjut (2–3 hari)
**Tujuan:** Pengawasan dan evaluasi mutu.

| # | Task | Output |
|---|------|--------|
| 8.1 | **Monitoring Pengisian** | Status per unit per hari, mode historis, quick switch bulan/custom, tombol kirim WA manual |
| 8.2 | **ATL Scheduler** | Auto-generate `atl_records` tiap tanggal 1 untuk mapping yang gagal bulan lalu (idempotent via firstOrCreate) |
| 8.3 | **Form Analisa Bulanan** | 2 kolom: Analisa Akar Masalah + Rencana Tindak Lanjut. Pantau Analisa di sisi Admin |
| 8.4 | **PDSA Scheduler** | Auto-generate `pdsa_records` tiap awal triwulan via `getAgregatTriwulan()` (idempotent, unique constraint) |
| 8.5 | **Form PDSA** | Wizard 4 step (Plan→Do→Study→Act), simpan draft, submit oleh `unit_manager` |
| 8.6 | **Bank PDSA (Admin)** | Review semua PDSA RS, cetak PDF final untuk akreditasi KARS |

---

## 📁 FASE 9 — Laporan & Export (4–5 hari)
**Tujuan:** Output dokumen resmi akreditasi. Fase paling kompleks — sengaja di akhir setelah semua data ada.

| # | Task | Output |
|---|------|--------|
| 9.1 | **Laporan Unit** | Filter Bulanan/Triwulan/Semester/Tahunan, tabel dinamis N&D, warna sel tercapai/tidak |
| 9.2 | **Laporan RS** | Per kategori (INM/IMP-RS/IMP-Unit), expandable row breakdown per unit, stacked text N/D |
| 9.3 | **Export Excel** | `WithCharts` PhpSpreadsheet native — Sheet TREND (line chart per indikator) + Sheet DATA (bar chart komparasi), format rowspan 2-baris untuk RS |
| 9.4 | **Export PDF** | Gotenberg + Chart.js — 3 halaman: tabel laporan, rekapitulasi bar chart, tren line chart per indikator. Tanda tangan digital via `mix-blend-mode` |
| 9.5 | **Figura Mutu** | Generate (Admin), preview fullscreen, upload background image (Admin), download PDF (unit_manager), cetak |
| 9.6 | **Queue setup** | Semua export via queue `low`, simpan ke R2, akses via `Storage::disk('r2')->temporaryUrl(\, now()->addMinutes(5))` (native Laravel — jangan generate URL manual), notifikasi bell Livewire saat selesai |

> ⚠️ **ExportLaporanPdfJob** wajib dibungkus `DB::transaction()` — ADR-008 Prinsip 6.

---

## ✅ FASE 10 — QA & Deploy (2–3 hari)

| # | Task | Output |
|---|------|--------|
| 10.1 | **Unit test** | Semua formula di `LaporanService`, validasi N>D, auto-lock logic, snapshot immutability, ATL/PDSA trigger |
| 10.2 | **Feature test** | Login rate limit, isolasi data unit, Admin input atas nama unit tercatat di audit log, export menghasilkan file valid |
| 10.3 | **Manual QA staging** | Semua alur end-to-end sesuai checklist per modul |
| 10.4 | **Security audit** | Argon2id, Signed URL R2 TTL 5 menit, RBAC per route, HTTPS enforced |
| 10.5 | **Production deploy** | `docker-compose.prod.yml`, APP_DEBUG=false, log level error |

---

## 📌 Dependency Map

```
Fase 1 (Infra)
    └── Fase 2 (DB + Models)
            └── Fase 3 (Auth)
                    └── Fase 4 (LaporanService) ← CRITICAL PATH
                            ├── Fase 5 (Master Data)
                            │       └── Fase 6 (Input & Locking)
                            │               ├── Fase 7 (Dashboard) ← paralel OK dengan Fase 6
                            │               └── Fase 8 (Monitoring & ATL/PDSA)
                            │                       └── Fase 9 (Laporan & Export)
                            │                               └── Fase 10 (QA & Deploy)
                            └── (Fase 7 juga butuh Fase 4 langsung)
```

---

## ⚠️ Anti-pattern yang Dilarang

| Larangan | Alasan |
|---|---|
| Query `SUM(N)/SUM(D)` di luar `LaporanService` | Melanggar SSOT — ADR-008 Prinsip 1 |
| Logic bisnis di Filament Page / Controller | Fat controller — ADR-008 Prinsip 2 |
| `Hash::check()` langsung terhadap `user->password` | Bypass guard, breaks SSO-readiness — ADR-017 |
| `Cache::forget()` tersebar di berbagai file | Harus terpusat di Observer/Listener — ADR-008 Prinsip 4 |
| `BookIndicator extends Model` | Harus `extends Pivot` — lihat ERD catatan implementasi |
| Export tanpa `DB::transaction()` | File partial bisa corrupt — ADR-008 Prinsip 6 |
| Hardcode `grace_period_days = 5` | Baca dari tabel `settings` — PRD section 20c |

---

## 📚 Referensi Utama per Fase

| Fase | Dokumen Wajib Baca |
|---|---|
| Fase 2 | `docs/erd/erd.md`, `docs/erd/schema.dbml`, `docs/engineering/ELOQUENT_STANDARDS.md` |
| Fase 3 | `docs/adr/015-enterprise-rbac-security-ui.md`, `docs/adr/017-auth-extensibility-baseline.md`, `docs/ops/rbac.md` |
| Fase 4 | `docs/adr/008-software-engineering-principles.md`, `docs/engineering/SERVICE_STANDARDS.md` |
| Fase 5 | `docs/prd.md` section 5–6, `docs/adr/003-ux-principles-decisions.md` |
| Fase 6 | `docs/prd.md` section 7, `docs/adr/004-input-data-harian-vs-bulanan.md`, `docs/adr/011-no-activity-input-zero-zero.md` |
| Fase 7 | `docs/prd.md` section 8, `docs/adr/001-dashboard-admin-design-decisions.md`, `docs/adr/009-global-period-context-admin-analytics.md` |
| Fase 8 | `docs/prd.md` section 11b–12, `docs/adr/012-pdsa-tindak-lanjut-capaian.md` |
| Fase 9 | `docs/prd.md` section 10, `docs/adr/002-queue-vs-synchronous-operations.md`, `docs/adr/006-file-storage-cloudflare-r2.md`, `docs/adr/016-pdf-export-driver-gotenberg.md` |
| Semua fase | `AI_AGENTS.md`, `docs/adr/008-software-engineering-principles.md` |


