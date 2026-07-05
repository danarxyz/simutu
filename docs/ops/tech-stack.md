# Tech Stack — SIMUTU
Rumah Sakit Prima Medika
Terakhir diperbarui: 16 April 2026

> Dokumen ini mencatat semua teknologi yang digunakan, versi, alasan pemilihan,
> kapabilitas yang dimanfaatkan untuk SIMUTU, dan Context7 Library ID untuk referensi dokumentasi up-to-date.

---

## Runtime & Framework Utama

### PHP 8.5
| | |
|---|---|
| **Versi** | 8.5 |
| **Peran** | Runtime bahasa server-side |
| **Alasan** | Versi terbaru dengan fitur modern (typed properties, fibers, enum, readonly classes) + memenuhi minimum requirement Laravel 13 (PHP 8.3+) |

**Kapabilitas yang dipakai di SIMUTU:**
| Fitur PHP | Dipakai Untuk |
|-----------|---------------|
| Typed properties | Model Eloquent type-safe (`int $numerator_value`) |
| Enum | Status capaian (`Tercapai`/`Tidak Tercapai`), target type (`maximize`/`minimize`) |
| Readonly properties | Snapshot kamus indikator di `book_indicators` — immutable setelah dibuat |
| Named arguments | Pemanggilan service method lebih readable |
| Fibers | Internal Livewire v4 untuk concurrency |

---

### Laravel 13
| | |
|---|---|
| **Versi** | 13.x (stable sejak 17 Maret 2026) |
| **Peran** | Framework web utama — routing, ORM, auth, queue, scheduler, cache |
| **Alasan** | Framework PHP terpopuler, zero breaking changes dari v12, support bug fixes hingga Q3 2027 + security hingga Q1 2028 |
| **Context7 ID** | `/websites/laravel_13_x` |
| **Docs** | https://laravel.com/docs/13.x |
| **Install** | `composer create-project laravel/laravel:^13.0 simutu` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Laravel 13 | Dipakai Untuk | Prioritas |
|------------------|---------------|-----------|
| **PHP Attributes untuk Job** | `#[Tries(3)]` `#[Timeout(120)]` `#[Queue('exports')]` di `ExportLaporanExcelJob` | Wajib |
| **Cache::remember()** | Cache hasil `LaporanService::getCapaianBulanan()` 15 menit di Redis | Wajib |
| **Cache::touch()** | Sliding expiration — perpanjang TTL cache saat data masih aktif diakses tanpa fetch ulang | Worth it |
| **Eloquent Observer** | `DailyInputObserver` → trigger invalidasi cache saat data berubah (ADR-008) | Wajib |
| **Laravel Event/Listener** | `DailyInputChanged` → `InvalidateLaporanCacheListener` — cache invalidation terpusat | Wajib |
| **Queue + Horizon** | Background job untuk export Excel/PDF agar tidak blocking UI | Wajib |
| **Scheduler** | Auto-lock periode H+3 pukul 00:05, reminder WA otomatis | Wajib |
| **Form Request** | `StoreDailyInputRequest` — validasi N>D, D=0, tanggal masa depan, periode is_open | Wajib |
| **DB::transaction()** | Bungkus `ExportLaporanExcelJob` — jika gagal tidak ada file partial | Wajib |
| **Typed Eloquent Properties** | Type-safe model properties, IDE-friendly, catch bug lebih awal | Worth it |
| **Soft Deletes** | Unit, User, Kamus Indikator — data historis tetap tersimpan saat dinonaktifkan | Wajib |
| **Rate Limiter** | Login rate limit 5x gagal → lock 10 menit | Wajib |
| **Session** | Unit selector (multi-unit user) disimpan di session | Wajib |

---

### Filament v5
| | |
|---|---|
| **Versi** | v5.3.2 (stable sejak 16 Januari 2026) |
| **Peran** | Admin panel builder — Resource CRUD, Form, Table, Widget, Dashboard, Auth |
| **Alasan** | Menggantikan kebutuhan buat admin UI dari scratch; v5 = v4 + Livewire v4; performa tabel 3× lebih cepat dari v3 |
| **Context7 ID** | `/websites/filamentphp_5_x` |
| **Docs** | https://filamentphp.com/docs |
| **Install** | `composer require filament/filament:"^5.0"` |
| **Catatan** | Livewire v4, Alpine.js v3, dan Tailwind v4 sudah **bundled** — tidak perlu install terpisah |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Filament v5 | Dipakai Untuk | Prioritas |
|-------------------|---------------|-----------|
| **Resource CRUD** | Manajemen Unit, User, Kamus Indikator, Buku, Mapping | Wajib |
| **Async Actions** | Export Excel/PDF — dispatch job, UI tidak freeze | Wajib |
| **Performa tabel 3×** | Listing Kamus Indikator, Kelola Data Unit, Laporan RS | Wajib |
| **Livewire Islands** | Dashboard Admin — 6+ widget render independen, widget lambat tidak block yang cepat | Worth it |
| **Non-blocking polling** | Form input real-time validasi lebih responsif | Worth it |
| **Partial rendering** | Re-render hanya section yang berubah di halaman Monitoring | Worth it |
| **`hiddenJs()` / `afterStateUpdatedJs()`** | Field conditional di form Kamus Indikator tanpa round-trip server | Nice to have |
| **JavaScript Actions** | Tombol deep link `wa.me` di kalender terkunci tanpa hit server | Nice to have |
| **Tailwind v4 + oklch colors** | Tema warna SIMUTU sesuai design guideline — color gamut P3 lebih vivid | Wajib |
| **Custom Page** | Dashboard Unit (kalender pengisian), halaman Laporan custom | Wajib |
| **Widget** | KPI Cards, Chart trend, Tabel indikator bermasalah, Ranking Unit, Monitoring grid | Wajib |
| **Wizard Form** | Form Kamus Indikator 4-langkah (21 field dibagi per step) | Worth it |
| **Table Filters** | Filter per unit, per bulan, per status di halaman Monitoring & Laporan | Wajib |
| **Bulk Actions** | Nonaktifkan banyak indikator sekaligus | Worth it |
| **Notifications** | Toast feedback setelah simpan, export selesai, kirim WA | Wajib |

---

## Frontend (Bundled dengan Filament v5)

### Livewire v4
| | |
|---|---|
| **Versi** | v4 (bundled Filament v5) |
| **Peran** | Reaktivitas UI server-side — form interaktif, real-time update tanpa SPA |
| **Context7 ID** | `/websites/livewire_laravel_4_x` |
| **Docs** | https://livewire.laravel.com |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Livewire v4 | Dipakai Untuk | Prioritas |
|-------------------|---------------|-----------|
| **State management via PHP properties** | Nilai N, D, tanggal di form input harian — sinkron server-client otomatis | Wajib |
| **Real-time validation** | Validasi N>D langsung saat ketik — error merah muncul tanpa submit | Wajib |
| **Livewire Islands** | Komponen dashboard render independen — KPI card tidak tunggu chart selesai | Worth it |
| **`wire:model.live`** | Binding dua arah form input harian | Wajib |
| **Lifecycle hooks** | `updated()`, `mount()` untuk inisialisasi dan reaksi perubahan field | Wajib |
| **Custom component** | Kalender pengisian (komponen di luar Filament) | Wajib |

### Alpine.js v3
| | |
|---|---|
| **Versi** | v3 (bundled Filament v5) |
| **Peran** | Interaktivitas ringan di sisi client tanpa server round-trip |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Alpine.js | Dipakai Untuk |
|----------------|---------------|
| `x-show` / `x-if` | Toggle visibility elemen UI (dropdown unit selector, tooltip monitoring grid) |
| `x-data` | State lokal komponen kecil (tab aktif di laporan, toggle chart 6/12 bulan) |
| `x-on:click` | Handler klik untuk aksi sederhana tanpa Livewire |

### Tailwind CSS v4
| | |
|---|---|
| **Versi** | v4 (bundled Filament v5) |
| **Peran** | Utility-first CSS framework |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Tailwind v4 | Dipakai Untuk |
|-------------------|---------------|
| oklch color space | Warna tema SIMUTU lebih vivid, konsisten dengan design guideline |
| CSS custom properties | Color tokens SIMUTU (`--color-primary`, dll) terintegrasi langsung |
| Responsive utilities | Halaman Unit RS mobile-friendly (min-width breakpoint) |

### Chart.js v4
| | |
|---|---|
| **Versi** | v4 |
| **Peran** | Grafik trend capaian indikator |
| **Install** | Via Filament widget atau `npm install chart.js` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Chart.js | Dipakai Untuk |
|----------------|---------------|
| Line chart | Tren capaian RS 12 bulan di Dashboard Admin |
| Line chart | Tren capaian indikator per unit di Dashboard Unit |
| Bar chart | Ranking capaian per unit di Laporan RS |
| Toggle dataset | Switch [6 bln] / [12 bln] di chart tren |

---

## Package Tambahan Laravel

### Spatie Laravel Permission v6
| | |
|---|---|
| **Versi** | v6 |
| **Peran** | RBAC — role & permission management |
| **Context7 ID** | `/websites/spatie_be_laravel-permission_v6` |
| **Install** | `composer require spatie/laravel-permission:^6.0` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur | Dipakai Untuk |
|-------|---------------|
| Role assignment | Admin, Staf Unit, Direktur |
| `hasRole()` / `can()` | Guard akses per halaman dan per aksi |
| Middleware `role:` | Proteksi route Filament per role |
| Filament Shield integration | Sync permission dengan Filament Resource otomatis |

### Spatie Laravel Activitylog v4
| | |
|---|---|
| **Versi** | v4 |
| **Peran** | Audit log — mencatat siapa, kapan, apa yang berubah |
| **Context7 ID** | `/spatie/laravel-activitylog` |
| **Install** | `composer require spatie/laravel-activitylog:^4.0` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur | Dipakai Untuk |
|-------|---------------|
| `LogsActivity` trait | Otomatis log CRUD pada Model (DailyInput, Unit, User, dll) |
| `old` dan `attributes` | Simpan nilai sebelum dan sesudah perubahan |
| Custom log name | Bedakan log per konteks (admin-action, system, user-action) |
| Manual log | Catat aksi khusus: Admin unlock periode, Admin input atas nama unit, kirim WA |

### Laravel Excel (maatwebsite) v4
| | |
|---|---|
| **Versi** | v4 |
| **Peran** | Export laporan ke format Excel (.xlsx) |
| **Context7 ID** | `/websites/laravel-excel` |
| **Install** | `composer require maatwebsite/excel:^4.0` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur | Dipakai Untuk |
|-------|---------------|
| `FromQuery` concern | Export dari Eloquent query langsung — efisien untuk data besar |
| `WithStyles` | Warna sel hijau (tercapai) / merah (tidak tercapai) di laporan |
| `WithHeadings` | Header kolom otomatis |
| `ShouldQueue` | Export dijalankan di background via Queue |
| Multiple sheets | Sheet per unit di laporan RS |

### spatie/laravel-pdf v2 + Gotenberg
| | |
|---|---|
| **Versi** | v2 (laravel-pdf) + Gotenberg 8 (Docker image) |
| **Peran** | Export laporan & figura mutu ke format PDF |
| **Alasan** | dompdf tidak bisa eksekusi JavaScript — Chart.js tidak bisa dirender di PDF. Gotenberg menggunakan headless Chromium yang render JS/CSS3 penuh. Lihat ADR-016. |
| **Install** | `composer require spatie/laravel-pdf` |
| **Gotenberg** | Tambah service `gotenberg/gotenberg:8` di `docker-compose.yml` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur | Dipakai Untuk |
|-------|---------------|
| Gotenberg driver | Render Blade + Chart.js ke PDF via headless Chromium |
| `Pdf::view()->format('a4')->save()` | Laporan Unit, Laporan RS, Figura Mutu |
| `saveQueued()` | Export PDF via queue `low` — tidak blocking UI (ADR-002) |
| Full CSS3 + JS | Chart.js bar/line chart di PDF, mix-blend-mode untuk TTD digital |

### Laravel Horizon v5
| | |
|---|---|
| **Versi** | v5 |
| **Peran** | Dashboard monitoring Redis queue |
| **Context7 ID** | `/laravel/horizon` |
| **Install** | `composer require laravel/horizon:^5.0` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur | Dipakai Untuk |
|-------|---------------|
| Queue monitoring dashboard | Pantau status job export Excel/PDF, notifikasi WA |
| Failed job management | Retry job yang gagal tanpa command line |
| Queue balancing | Prioritas queue `exports` vs `notifications` |
| Metrics | Throughput, wait time, runtime per job |

---

## Database & Cache

### PostgreSQL 18.3
| | |
|---|---|
| **Versi** | 18.3 (GA sejak 25 September 2025, latest minor 26 Februari 2026) |
| **Peran** | Database utama — semua data SIMUTU |
| **Alasan** | Stable dan diadopsi Google Cloud SQL & Amazon RDS sebagai default. EOL November 2030 (~4.5 tahun support). Upgrade dari PG 16 yang ada di PRD awal. |
| **Docker image** | `postgres:18-alpine` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur PG 18 | Dipakai Untuk | Prioritas |
|-------------|---------------|-----------|
| **Async I/O** | Query `SUM(N)/SUM(D)` paralel saat banyak widget dashboard aktif sekaligus | Wajib (otomatis) |
| **uuidv7()** | Primary key timestamp-ordered — insert `daily_inputs` lebih efisien, index B-tree tidak sering rebalance | Worth it |
| **Skip Scan** | Index `(mapping_id, input_date)` tetap terpakai meski query hanya filter `input_date` | Wajib (otomatis) |
| **MVCC + REPEATABLE READ** | `ExportLaporanExcelJob` bungkus `DB::transaction()` — snapshot data konsisten selama export tanpa locking (ADR-008) | Wajib |
| **RETURNING OLD and NEW** | Audit log nilai sebelum & sesudah update `daily_inputs` dalam satu query | Nice to have |
| **Temporal constraints** | Constraint range untuk `submission_periods` — cegah overlap periode | Nice to have |
| **JSONB** | Simpan `snapshot_data` di `book_indicators` — 21 field kamus saat indikator dipilih | Wajib |
| **Unique constraint** | `(mapping_id, input_date)` di `daily_inputs` — cegah duplikasi input | Wajib |
| **Partial index** | Index hanya pada `submission_periods` yang `is_open = true` | Worth it |

**Index yang direncanakan:**
```sql
-- daily_inputs (tabel paling sering di-query)
CREATE INDEX idx_daily_inputs_mapping_date ON daily_inputs (mapping_id, input_date);
UNIQUE (mapping_id, input_date);

-- indicator_unit_mappings
CREATE INDEX idx_mappings_unit ON indicator_unit_mappings (unit_id);
CREATE INDEX idx_mappings_book ON indicator_unit_mappings (book_id);

-- submission_periods
CREATE INDEX idx_periods_unit_period ON submission_periods (unit_id, period_year, period_month);
CREATE INDEX idx_periods_open ON submission_periods (unit_id) WHERE is_open = true;
```

### Redis 7.x
| | |
|---|---|
| **Versi** | 7.x |
| **Peran** | Cache layer + Queue driver |
| **Alasan** | Performa tinggi untuk in-memory cache & queue, native support Laravel |
| **Docker image** | `redis:7-alpine` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur Redis | Dipakai Untuk | Prioritas |
|-------------|---------------|-----------|
| **Cache driver** | Simpan hasil `LaporanService::getCapaianBulanan()` — TTL 15 menit | Wajib |
| **Cache::touch()** | Sliding expiration — perpanjang TTL tanpa fetch ulang (Laravel 13) | Worth it |
| **Queue driver** | Antrian job: `ExportLaporanExcelJob`, `SendWhatsAppReminderJob` | Wajib |
| **Queue priorities** | Queue `exports` dan `notifications` terpisah — beda prioritas | Worth it |

**Format cache key (sesuai ADR-008):**
```
capaian:{mappingId}:{tahun}:{bulan}         → per mapping per bulan
capaian:unit:{unitId}:{tahun}:{bulan}        → agregat per unit
capaian:rs:{bookId}:{tahun}:{bulan}          → agregat RS
monitoring:progress:{unitId}:{tahun}:{bulan} → progress pengisian harian
```

---

## Infrastruktur

### Nginx Alpine
| | |
|---|---|
| **Peran** | Web server / reverse proxy |
| **Docker image** | `nginx:alpine` |

**Kapabilitas yang dipakai di SIMUTU:**

| Fitur | Dipakai Untuk | Env |
|-------|---------------|-----|
| HTTP/1.1 | Local development (tanpa SSL) | Dev |
| **HTTP/2 + SSL** | Staging & Production — Livewire lebih efisien (header compression, multiplexing request paralel) | Prod |
| HTTPS redirect | Semua request HTTP di-redirect ke HTTPS | Prod |
| Gzip compression | Kompres response HTML/CSS/JS | Prod |
| Static file serving | Asset Filament/CSS/JS langsung dari Nginx tanpa lewat PHP | Wajib |

### Docker + Docker Compose
| | |
|---|---|
| **Peran** | Containerisasi development & production environment |
| **Alasan** | Konsistensi environment — developer baru cukup `docker compose up` |

**Services yang dijalankan:**

| Service | Image | Env |
|---------|-------|-----|
| `app` | `php:8.5-fpm-alpine` | Dev + Prod |
| `webserver` | `nginx:alpine` | Dev + Prod |
| `db` | `postgres:18-alpine` | Dev + Prod |
| `redis` | `redis:7-alpine` | Dev + Prod |
| `horizon` | (sama dengan `app`) | Dev + Prod |
| `scheduler` | (sama dengan `app`) | Dev + Prod |
| `mailpit` | `axllent/mailpit` | Dev only |
| `gotenberg` | `gotenberg/gotenberg:8` | Dev + Prod |

---

## File Storage

### Local Storage
| | |
|---|---|
| **Peran** | Simpan file hasil export Excel & PDF (`storage/app/private/`) dan backup database (`storage/app/backups/`) |
| **Alasan** | Skala satu RS tidak butuh off-site storage; file export ephemeral (auto-delete 24 jam). Rencana awal Cloudflare R2 dibatalkan — lihat `docs/adr/006-file-storage-local.md` |
| **Catatan** | `FILESYSTEM_DISK=local` di semua environment. Akses download hanya via endpoint auth-gated (`/exports/{id}/download`), bukan URL storage langsung |

---

## Integrasi Eksternal

### Fonnte API
| | |
|---|---|
| **Peran** | Kirim notifikasi WhatsApp reminder pengisian ke PIC unit |
| **Docs** | https://fonnte.com/api |
| **Catatan** | Dipakai via HTTP request dari `SendWhatsAppReminderJob` (background queue). API key disimpan di `.env` |

---

## Development Tools

### Laravel Telescope
| | |
|---|---|
| **Versi** | v5 |
| **Peran** | Debugging — inspect request, query, job, cache, mail di dev/staging |
| **Install** | `composer require laravel/telescope --dev` |
| **Catatan** | Aktif hanya di `local` dan `staging` environment. Nonaktif di production. |

### Mailpit
| | |
|---|---|
| **Peran** | Email testing lokal — tangkap email (reset password, dll) tanpa kirim ke inbox nyata |
| **Docker image** | `axllent/mailpit` |
| **Catatan** | Dev only. UI di `http://localhost:8025` |

---

## CI/CD & Version Control

### GitLab CI/CD
| | |
|---|---|
| **Peran** | Automated testing & deployment pipeline |
| **Strategy** | GitFlow Lite: `feature/*` → `develop` → `main` |
| **Pipeline** | Lint → Test → Build → Deploy Staging (develop) / Deploy Prod (main, manual approval) |

---

---

## Kapabilitas Menarik dari Docs (Digali via Context7)

> Bagian ini mencatat fitur-fitur non-obvious dari masing-masing stack yang berpotensi memunculkan ide implementasi keren di SIMUTU — baik standalone maupun dikombinasikan.

---

### PostgreSQL 18 — Window Functions

Sumber: https://www.postgresql.org/docs/18/functions-window

Window functions memungkinkan kalkulasi analitik **tanpa subquery terpisah** dan **tanpa GROUP BY yang membuang baris**. Setiap baris tetap ada, tapi dapat nilai agregat dari "jendela" row di sekitarnya.

```sql
-- Ranking unit berdasarkan capaian bulan ini — langsung dari SQL
SELECT
    u.name AS unit,
    AVG(capaian_persen) AS capaian,
    RANK() OVER (ORDER BY AVG(capaian_persen) DESC) AS ranking,
    LAG(AVG(capaian_persen)) OVER (ORDER BY bulan) AS capaian_bulan_lalu,
    AVG(capaian_persen) - LAG(AVG(capaian_persen)) OVER (ORDER BY bulan) AS delta
FROM ...
```

**Fungsi yang tersedia:**

| Fungsi | Kegunaan untuk SIMUTU |
|--------|----------------------|
| `RANK()` / `DENSE_RANK()` | Ranking Unit — Top 3 & Bottom 3 di Dashboard Admin, tanpa query terpisah |
| `LAG(nilai, 1)` | Ambil capaian bulan lalu untuk perbandingan trend — "naik/turun X%" |
| `LEAD(nilai, 1)` | Prediksi nilai bulan depan (proyeksi sederhana) |
| `SUM() OVER (ORDER BY bulan)` | Running total capaian sepanjang tahun |
| `AVG() OVER (ROWS BETWEEN 2 PRECEDING AND CURRENT ROW)` | Moving average 3 bulan — trend yang lebih smooth |

**Ide kombinasi:**
- `LAG()` + `LaporanService` → satu query hasilkan capaian bulan ini + bulan lalu sekaligus → KPI Card "naik/turun X% vs bulan lalu" tanpa query kedua
- `RANK()` → Ranking Unit di Dashboard tanpa sort manual di PHP

---

### PostgreSQL 18 — Materialized Views

Sumber: https://www.postgresql.org/docs/18/rules-materializedviews

Materialized View = hasil query yang **disimpan sebagai tabel fisik**. Jauh lebih cepat dari query langsung, di-refresh secara terjadwal.

```sql
-- Pre-compute capaian bulanan semua mapping — refresh tiap malam
CREATE MATERIALIZED VIEW mv_capaian_bulanan AS
SELECT
    m.id AS mapping_id,
    m.unit_id,
    m.book_id,
    EXTRACT(YEAR FROM d.input_date) AS tahun,
    EXTRACT(MONTH FROM d.input_date) AS bulan,
    SUM(d.numerator_value)::numeric AS total_n,
    SUM(d.denominator_value)::numeric AS total_d,
    ROUND(SUM(d.numerator_value)::numeric / NULLIF(SUM(d.denominator_value), 0) * 100, 1) AS capaian_persen
FROM daily_inputs d
JOIN indicator_unit_mappings m ON m.id = d.mapping_id
GROUP BY m.id, m.unit_id, m.book_id, tahun, bulan;

CREATE UNIQUE INDEX ON mv_capaian_bulanan (mapping_id, tahun, bulan);
```

**Kapan berguna:**
- Data bulan-bulan lalu (sudah terkunci) tidak akan berubah → cocok di-cache permanen di materialized view
- Dashboard yang load data 12 bulan sekaligus → baca dari MV bukan kalkulasi ulang

**Ide kombinasi:**
- Laravel Scheduler `REFRESH MATERIALIZED VIEW CONCURRENTLY` tiap malam pukul 01:00 → data historis selalu fresh tapi tidak perlu Redis cache
- `mv_capaian_bulanan` + `RANK()` → Laporan RS yang load instan meski data setahun penuh

---

### PostgreSQL 18 — Generated Columns (Virtual)

Sumber: https://www.postgresql.org/docs/18/ddl-generated-columns

Kolom yang nilainya **dihitung otomatis dari kolom lain**, tidak perlu disimpan manual.

```sql
-- Contoh: status capaian langsung dari DB
-- (Catatan: di SIMUTU ini dihitung di service layer sesuai ADR-008,
--  tapi generated column bisa dipakai untuk data lain)
ALTER TABLE units ADD COLUMN display_code TEXT
    GENERATED ALWAYS AS (UPPER(LEFT(name, 3)) || '-' || CAST(id AS TEXT)) STORED;
```

**Kapan berguna di SIMUTU:**
- Kode display unit otomatis dari nama
- Field computed sederhana yang sering di-filter/di-sort

---

### Livewire v4 — `#[Lazy]` + `@island`

Sumber: https://livewire.laravel.com/docs/4.x/attribute-lazy & nesting

Dua mekanisme deferred rendering yang berbeda tapi saling melengkapi:

```php
// #[Lazy] — komponen tidak di-render sampai masuk viewport
#[Lazy]
class CapaianChartWidget extends Component
{
    public function mount()
    {
        // Query berat ini tidak jalan sampai user scroll ke widget
        $this->data = LaporanService::getTrend12Bulan();
    }
}
```

```blade
{{-- @island — render independen, tidak tunggu widget lain --}}
@island(lazy: true)
    <div>{{ $this->rankingUnit }}</div>
@endisland

@island(name: 'chart')
    <div>{{ $this->trendChart }}</div>
@endisland
```

**Ide kombinasi untuk Dashboard Admin:**
- KPI Cards → render normal (data ringan)
- Chart trend 12 bulan → `#[Lazy]` — tidak di-render sampai user scroll
- Ranking Unit → `@island(lazy: true)` — load independen, tidak tunggu chart
- Monitoring grid → `@island` — isolasi, error di sini tidak crash widget lain

---

### Livewire v4 — `#[Url]` — State Tersimpan di URL

Sumber: https://livewire.laravel.com/docs/4.x/url

Filter dan state komponen **otomatis tersinkron ke URL** — bisa di-share, bisa di-bookmark, back/forward browser tetap benar.

```php
use Livewire\Attributes\Url;

class MonitoringPengisian extends Component
{
    #[Url(as: 'bulan', history: true)]
    public int $bulan;

    #[Url(as: 'tahun', history: true)]
    public int $tahun;

    #[Url(as: 'unit')]
    public ?int $unitId = null;
}
```

**Hasil:** URL berubah jadi `/monitoring?bulan=3&tahun=2026&unit=5` → bisa di-copy dan dikirim ke rekan kerja, langsung buka dengan filter yang sama.

**Ide di SIMUTU:**
- Halaman Monitoring → filter bulan/tahun tersimpan di URL
- Halaman Laporan → periode yang dipilih ada di URL → bisa dibookmark
- `history: true` → tombol back browser kembali ke filter sebelumnya

---

### Livewire v4 — `#[Computed]` — Memoized Property

Sumber: https://livewire.laravel.com/docs/4.x/components

Property yang nilainya **dihitung sekali per request** dan di-cache dalam memori — dipanggil berkali-kali di Blade, query DB hanya sekali.

```php
use Livewire\Attributes\Computed;

class DashboardUnit extends Component
{
    #[Computed]
    public function capaianBulanIni(): array
    {
        // Query ini hanya jalan SEKALI meski dipanggil 5x di Blade
        return LaporanService::getCapaianBulananUnit(
            $this->unitId, now()->year, now()->month
        );
    }
}
```

**Ide di SIMUTU:**
- Widget dashboard yang reuse data yang sama di berbagai bagian template — hanya satu DB call
- Kombinasi dengan `#[Lazy]` → computed tidak jalan sama sekali sampai widget masuk viewport

---

### Livewire v4 — `#[Async]` — Fire and Forget

Sumber: https://livewire.laravel.com/docs/4.x/attribute-async

Method Livewire yang dijalankan **tanpa menunggu hasilnya** — UI tidak freeze, user bisa langsung lanjut.

```php
use Livewire\Attributes\Async;

class MonitoringPengisian extends Component
{
    #[Async]
    public function kirimReminderWA(int $unitId): void
    {
        // Ini jalan di background — tombol langsung aktif kembali
        SendWhatsAppReminderJob::dispatch($unitId, auth()->id());
        $this->dispatch('reminder-terkirim', unitId: $unitId);
    }
}
```

**Ide di SIMUTU:**
- Tombol "Kirim Reminder WA" di Monitoring → tidak freeze halaman saat dispatch job
- Log aksi kirim WA di background tanpa delay ke user

---

### Laravel 13 — Job Batching dengan Progress Callback

Sumber: https://laravel.com/docs/13.x/queues

Dispatch banyak job sekaligus, pantau progress, dan jalankan callback saat selesai.

```php
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;

// Export semua unit sekaligus — paralel
$batch = Bus::batch(
    Unit::active()->get()->map(
        fn($unit) => new ExportLaporanUnitJob($unit->id, $tahun, $bulan)
    )
)->then(function (Batch $batch) {
    // Semua selesai → kirim notifikasi ke Admin
    Notification::send(auth()->user(), new ExportSelesaiNotification($batch));
})->catch(function (Batch $batch, Throwable $e) {
    Log::error('Batch export gagal', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);
})->dispatch();

return $batch->id; // Bisa dipakai untuk tracking progress
```

**Ide di SIMUTU:**
- "Export semua laporan unit" → satu klik, semua unit di-export paralel → selesai lebih cepat
- Progress bisa ditampilkan di UI: "3 dari 12 unit selesai di-export"
- `->then()` → kirim email/notifikasi ke Admin saat semua export selesai

---

### Filament v5 — Stats Widget dengan Live Polling

Sumber: https://filamentphp.com/docs/5.x/widgets/stats-overview

KPI Cards di Filament bisa **auto-refresh** tanpa user reload halaman.

```php
class DashboardStatsWidget extends StatsOverviewWidget
{
    // Default: refresh tiap 5 detik
    // Ubah ke 30 detik untuk mengurangi load server
    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        return [
            Stat::make('Capaian RS', LaporanService::getCapaianRS())
                ->description('vs bulan lalu')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Pengisian Hari Ini', "{$terisi}/{$total} unit")
                ->chart([...sparkline data...])
                ->color($terisi === $total ? 'success' : 'warning'),
        ];
    }
}
```

**Ide kombinasi:**
- Polling 30s + Redis cache 15 menit → KPI Cards selalu fresh tapi DB tidak kena hammering setiap 5 detik dari semua user yang buka dashboard
- Polling dimatikan (`null`) di halaman non-dashboard untuk hemat resource

---

### Kombinasi Paling Powerful

| Kombinasi | Hasil | Cocok Untuk |
|-----------|-------|-------------|
| `LAG()` Window Function + `LaporanService` | Satu query → capaian bulan ini + bulan lalu + delta | KPI Card "naik X% vs bulan lalu" |
| `RANK()` + Materialized View | Ranking unit instan dari data pre-computed | Ranking widget Dashboard Admin |
| Materialized View + Laravel Scheduler | Refresh MV tiap malam → data historis cepat tanpa Redis | Laporan RS 12 bulan |
| `#[Lazy]` + `@island` + `#[Computed]` | Widget dashboard load progresif, query hanya jalan saat dibutuhkan | Dashboard Admin dengan 6+ widget |
| `#[Url]` + `history: true` | Filter Monitoring tersimpan di URL, back/forward browser benar | Halaman Monitoring & Laporan |
| `#[Async]` + Job Batching | Kirim semua WA paralel tanpa freeze UI | Reminder WA bulk dari Monitoring |
| Filament Polling + Redis Cache | Dashboard auto-refresh tiap 30s, ambil dari cache bukan DB | KPI Cards Dashboard |
| Job Batch + `->then()` callback | Export semua unit paralel → notifikasi saat semua selesai | Export Laporan RS bulk |

---

## Cara Query Dokumentasi

Gunakan Context7 MCP untuk mendapatkan dokumentasi terkini:

```
Library                | Context7 ID
-----------------------|------------------------------------------
Laravel 13             | /websites/laravel_13_x
Filament v5            | /websites/filamentphp_5_x
Livewire v4            | /websites/livewire_laravel_4_x
PostgreSQL 18          | /websites/postgresql_18
Spatie Permission v6   | /websites/spatie_be_laravel-permission_v6
Spatie Activitylog v4  | /spatie/laravel-activitylog
Laravel Excel          | /websites/laravel-excel
Laravel Horizon        | /laravel/horizon
spatie/laravel-pdf     | (lihat docs.spatie.be/laravel-pdf)
```




