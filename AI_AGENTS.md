# 🤖 AI Agent Operational Manual — SIMUTU
**Project:** Sistem Indikator Mutu — Rumah Sakit Prima Medika
**Core Stack:** PHP 8.5 | Laravel 13 | Filament v5 | PostgreSQL 18.3 | Redis 7.x | Cloudflare R2
**Terakhir diperbarui:** 2026-04-16

---

## 🧭 DOCUMENTATION MAP
Baca **hanya file yang relevan** untuk task yang sedang dikerjakan. Jangan baca semua sekaligus.

| TASK | FILE YANG DIBACA | ALASAN |
|:-----|:-----------------|:-------|
| Database / Migrations | `docs/erd/erd.md`, `docs/erd/schema.dbml` | Schema, relasi, unique constraints, catatan implementasi kritis |
| Models / Eloquent | `docs/engineering/ELOQUENT_STANDARDS.md` | SoftDeletes, Pivot, Global Scope, withTrashed, race condition |
| Auth & Login | `docs/adr/015-enterprise-rbac-security-ui.md`, `docs/adr/017-auth-extensibility-baseline.md` | Username login, SSO-readiness, jangan Hash::check() langsung |
| RBAC / Permission | `docs/ops/rbac.md` | 4 role canonical, permission matrix per fitur, UnitScope model list |
| Kalkulasi Capaian | `docs/adr/008-software-engineering-principles.md`, `docs/engineering/SERVICE_STANDARDS.md` | SSOT LaporanService, cache key format, presisi 2 desimal |
| Input Harian | `docs/prd.md` section 7, `docs/adr/004-input-data-harian-vs-bulanan.md`, `docs/adr/011-no-activity-input-zero-zero.md` | Validasi N>D, N=0 D=0, locking, backfill |
| Dashboard | `docs/prd.md` section 8, `docs/adr/001-dashboard-admin-design-decisions.md` | KPI cards, formula Capaian RS, onboarding mode |
| PDSA / ATL | `docs/prd.md` section 11b, `docs/adr/012-pdsa-tindak-lanjut-capaian.md` | Trigger triwulan, atl_records bulanan, scheduler idempotent |
| Laporan & Export | `docs/prd.md` section 10, `docs/adr/002-queue-vs-synchronous-operations.md`, `docs/adr/016-pdf-export-driver-gotenberg.md` | Format tabel, queue low, Gotenberg, Excel WithCharts |
| UI / UX | `docs/design/guidelines.md`, `docs/adr/003-ux-principles-decisions.md` | Warna, persona, validasi blur, wizard draft |
| Deployment / Infra | `docs/architecture/system-architecture.md`, `docs/ops/operations.md` | Docker services, R2, queue priority, scheduler tasks |
| Semua keputusan arsitektur | `docs/adr/*.md` | 17 ADR — rujukan utama untuk "kenapa" sebuah keputusan dibuat |

---

## 🚫 THE PROTOTYPE TRAP (CRITICAL)
- Folder `prototype/` berisi file **HTML/JS statis** — sudah **DIDEPRESIASI** per ADR-015.
- **JANGAN** copy-paste kode dari `prototype/`.
- **SELALU** implementasi menggunakan **Filament v5 Components** dan **Blade/Livewire** patterns.

---

## 🛠️ MANDATORY ENGINEERING RULES

### 1. Terminologi UI
- Internal/Database: `numerator` & `denominator`
- UI untuk role Unit RS: **"Pembilang"** & **"Penyebut"**

### 2. Logic N=0, D=0 (ADR-011)
- `N=0, D=0` diizinkan di database — artinya "tidak ada pasien/tindakan hari itu"
- Kalkulasi bulanan **WAJIB** mengecualikan hari dengan `D=0`
- Formula: `SUM(N where D>0) / SUM(D where D>0) * 100`
- `N>D` → diblokir di Livewire (UX) + FormRequest (security) + DB CHECK constraint (safety net)

### 3. SSOT — Single Source of Truth (ADR-008)
- Semua kalkulasi capaian **HANYA** boleh ada di `app/Services/LaporanService.php`
- Jangan hitung `SUM(N)/SUM(D)` di Controller, Widget, Job, atau View
- Kolom `result` di `daily_inputs` **tidak ada** — selalu dihitung on-the-fly via Accessor

### 4. Caching (ADR-008)
- Gunakan Redis dengan format cache key yang sudah ditetapkan:
```
capaian:{mappingId}:{tahun}:{bulan}              → per mapping per bulan (TTL 15 menit)
capaian:unit:{unitId}:{tahun}:{bulan}            → agregat per unit
capaian:rs:{bookId}:{tahun}:{bulan}              → agregat RS
capaian:triwulan:{mappingId}:{tahun}:{triwulan}  → per mapping per triwulan Q1-Q4
capaian:semester:{mappingId}:{tahun}:{semester}  → per mapping per semester
capaian:tahunan:{mappingId}:{tahun}              → per mapping full year
monitoring:progress:{unitId}:{tahun}:{bulan}     → progress pengisian harian
pdsa:pending:{unitId}                            → count PDSA pending (TTL 5 menit)
atl:pending:{unitId}                             → count ATL pending (TTL 5 menit)
```
- Invalidasi cache **WAJIB** terpusat di `DailyInputObserver` → Event → Listener. Jangan `Cache::forget()` di tempat lain.

### 5. Auth Abstraction (ADR-017)
- **SELALU** pakai `Auth::attempt()`, `Auth::user()`, `Auth::check()`
- **DILARANG** raw `Hash::check($input, $user->password)` — bypass guard
- `users.password` adalah **nullable** (SSO-readiness v2) — jangan assume selalu ada
- `users.auth_provider` default `'local'` — v1 local only, v2 bisa `sso` atau `ldap`
- Login menggunakan **username**, bukan email

### 6. Security (ADR-010)
- Password hashing: **Argon2id** — cukup set `'driver' => 'argon2id'` di `config/hashing.php`. Tidak perlu implementasi manual.
- File export disimpan di Cloudflare R2 private bucket
- Akses file via **Signed URL TTL 5 menit** — gunakan `Storage::disk('r2')->temporaryUrl($path, now()->addMinutes(5))` (native Laravel, tidak perlu custom)
- DB PostgreSQL tidak di-expose ke host di production (internal Docker network only)

### 7. Presisi Desimal
- Hasil capaian: `round($value, 2)` lalu strip trailing zeros
- Output: `87.55%`, `100%`, `0%` — **bukan** `100.00%` atau `87.550%`
- Implementasi: `rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.')` — satu baris PHP, tidak perlu library

### 8. Grace Period
- Default: **5 hari** setelah akhir bulan
- Dibaca dari tabel `settings` key `grace_period_days` — **jangan hardcode**
- Scheduler auto-lock pukul 00:05 setiap hari

---

## 🏗️ GUNAKAN YANG SUDAH ADA — JANGAN BANGUN ULANG

Hal-hal berikut **sudah tersedia di Laravel/Filament**. Jangan implementasi dari nol.

### Auth & Security
| Kebutuhan | Cara yang Benar | JANGAN |
|-----------|----------------|--------|
| Rate limit login 5x | Override `rateLimit()` di custom `Login` class via `WithRateLimiting` trait bawaan Filament | Tulis `RateLimiter::tooManyAttempts()` manual dari nol |
| Session timeout 120 menit | Set `SESSION_LIFETIME=120` di `.env` | Buat middleware custom |
| Argon2id hashing | Set `'driver' => 'argon2id'` di `config/hashing.php` | Implementasi hashing manual |
| Signed URL R2 | `Storage::disk('r2')->temporaryUrl($path, now()->addMinutes(5))` | Generate URL manual |

### Filament UI
| Kebutuhan | Cara yang Benar | JANGAN |
|-----------|----------------|--------|
| Wizard 4 step Kamus Indikator | `Wizard::make([Wizard\Step::make('Identitas')...])` — built-in Filament | Buat multi-step form custom |
| Soft delete + restore di tabel | `RestoreAction::make()`, `TrashedFilter::make()` — built-in Filament | Buat action/filter custom |
| Confirmation dialog dengan input | `Action::make()->requiresConfirmation()->form([TextInput::make('alasan')])` | Buat modal custom |
| Toast / notifikasi | `Notification::make()->title('...')->success()->send()` — built-in Filament | Buat notifikasi custom |
| Rate limit action berbahaya | `Action::make()->rateLimit(5)` — built-in Filament | Implementasi manual |

### Laravel
| Kebutuhan | Cara yang Benar | JANGAN |
|-----------|----------------|--------|
| Race condition firstOrCreate | `catch (UniqueConstraintViolationException $e)` — exception spesifik Laravel 10+ | `catch (\Exception $e)` generic |
| Strip trailing zeros | `rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.')` | Install library tambahan |
| Export via queue | Implement `ShouldQueue` concern di Export class | Dispatch job manual |

---

## 🔄 EXECUTION WORKFLOW
Setiap kali menerima task, ikuti langkah ini:

1. **Identifikasi Persona:** Admin (Desktop), Operator (Mobile), Manager (Desktop), atau Direktur?
2. **Cek "Gunakan yang Sudah Ada":** Apakah ada di tabel di atas? Gunakan itu.
3. **Konsultasi Documentation Map:** Baca file spesifik dari tabel di atas
4. **Cek ADR terkait:** Apakah ada keputusan arsitektur yang mempengaruhi implementasi?
5. **Draft Plan:** Ajukan solusi berbasis Laravel 13 / Filament v5
6. **Implement:** Kode yang idiomatic, thin controller, logic di Service
7. **Verify:** Pastikan comply dengan semua ADR dan PRD logic

---

## ⚠️ ANTI-PATTERN YANG DILARANG

| Larangan | Kenapa |
|----------|--------|
| Query `SUM(N)/SUM(D)` di luar `LaporanService` | Melanggar SSOT — ADR-008 |
| Logic bisnis di Filament Page / Controller | Fat controller — ADR-008 |
| `Hash::check()` langsung terhadap `user->password` | Bypass guard, breaks SSO-readiness — ADR-017 |
| `Cache::forget()` tersebar di berbagai file | Harus terpusat di Observer — ADR-008 |
| `BookIndicator extends Model` | Harus `extends Pivot` — ERD catatan implementasi |
| Export tanpa `DB::transaction()` | File partial bisa corrupt — ADR-008 Prinsip 6 |
| Hardcode `grace_period_days = 5` | Baca dari tabel `settings` — PRD section 20c |
| Copy-paste dari folder `prototype/` | Didepresiasi — ADR-015 |
| `withoutGlobalScope(UnitScope::class)` manual di query | Gunakan role-aware scope — ELOQUENT_STANDARDS |
| Middleware custom untuk session timeout | Cukup `SESSION_LIFETIME=120` di `.env` |
| Generate Signed URL manual | Gunakan `Storage::disk('r2')->temporaryUrl()` |
| Wizard multi-step custom | Gunakan Filament `Wizard` component |
| Modal konfirmasi custom | Gunakan `->requiresConfirmation()->form()` di Action |

---

## 📚 CONTEXT7 REFERENCE
Gunakan library ID berikut untuk mendapatkan dokumentasi terkini via Context7 MCP:

| Library | Context7 ID |
|---------|-------------|
| Laravel 13 | `/websites/laravel_13_x` |
| Filament v5 | `/websites/filamentphp_5_x` |
| Livewire v4 | `/websites/livewire_laravel_4_x` |
| PostgreSQL 18 | `/websites/postgresql_18` |
| Spatie Permission v6 | `/websites/spatie_be_laravel-permission_v6` |
| Spatie Activitylog v4 | `/spatie/laravel-activitylog` |
| Laravel Excel | `/websites/laravel-excel` |
| Laravel Horizon | `/laravel/horizon` |
| spatie/laravel-pdf | `(lihat docs.spatie.be/laravel-pdf)` |

---

## 🗺️ ROLE REFERENCE

| Role Spatie | Persona | Akses Utama |
|-------------|---------|-------------|
| `admin` | Admin / Komite Mutu | God-mode — semua fitur kecuali input sebagai unit |
| `unit_operator` | Petugas Operasional (Mobile) | Input harian, kalender, backfill |
| `unit_manager` | Manajer / Ka. Ruangan (Desktop) | Laporan, PDSA, Figura Mutu |
| `direktur` | Direktur / Manajemen | Read-only + export RS |

**UnitScope** diterapkan ke model: `IndicatorUnitMapping`, `SubmissionPeriod`, `DailyInput`, `PdsaRecord`, `AtlRecord`
