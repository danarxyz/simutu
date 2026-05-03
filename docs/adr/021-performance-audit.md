# ADR-021 — Performance Audit
**Tanggal:** 2026-05-01
**Status:** Accepted

---

## Konteks

Audit performa menyeluruh terhadap query database, cache strategy, N+1 patterns, dan Horizon queue architecture di SIMUTU. Dijalankan sebelum sistem dipakai oleh banyak user di RS Prima Medika.

Scope audit: `LaporanService`, `BaseLaporanRs`, `LaporanUnit` (unit panel), `MonitoringPengisian`, `DailyInputForm`, `InvalidateLaporanCacheListener`, semua migration (index DB), dan `config/horizon.php`.

---

## Temuan

### 🔴 CRITICAL

#### C1 — MonitoringPengisian L1: N+1 per unit (2N + 2 queries)

**File:** `app/Livewire/Admin/MonitoringPengisian.php:55–131`

`unitStats` computed property:
```php
$units = Unit::where('is_active', true)->with('picUser')->get(); // 2 queries (units + picUser)

return $units->map(function (Unit $unit) {
    $mappingIds = IndicatorUnitMapping::where('unit_id', $unit->id)->pluck('id'); // +1 per unit
    $inputsByDate = DailyInput::whereIn('mapping_id', $mappingIds)->...->get();   // +1 per unit
});
```

Untuk 20 unit aktif: **42 queries** per render L1. Dua kali `unset($this->unitStats)` (navigasi bulan, kembali ke L1) = 84 queries.

**Fix:** Batch kedua inner query jadi 2 query total:
```php
// Semua unit ID
$unitIds = $units->pluck('id');

// 1 query: semua mappings untuk semua unit
$mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
    ->whereIn('unit_id', $unitIds)
    ->select(['id', 'unit_id'])
    ->get()
    ->groupBy('unit_id');

// 1 query: semua inputs bulan ini untuk semua mappings
$allMappingIds = $mappingsByUnit->flatten()->pluck('id');
$inputsByUnitDate = DailyInput::whereIn('mapping_id', $allMappingIds)
    ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
    ->where('input_date', '<=', Carbon::create($year, $month, 1)->endOfMonth())
    ->select(['mapping_id', 'input_date', 'numerator_value', 'denominator_value'])
    ->get()
    ->groupBy(fn ($i) => /* ... map ke unit_id */);
```

Total: **4 queries** (units + picUser + mappings + inputs) dari 42.

---

#### C2 — `whereMonth`/`whereYear` tidak sargable — full scan tiap bulan

**File:** `app/Services/LaporanService.php:33–37`, `app/Livewire/Admin/MonitoringPengisian.php:159–162`, `app/Livewire/Admin/MonitoringPengisian.php:341–346`

```php
// Laravel whereMonth/whereYear → PostgreSQL:
// EXTRACT(MONTH FROM input_date) = 3 AND EXTRACT(YEAR FROM input_date) = 2026
// → TIDAK bisa pakai index (mapping_id, input_date) → sequential scan
->whereMonth('input_date', $bulan)
->whereYear('input_date', $tahun)
```

PostgreSQL tidak bisa menggunakan B-tree index pada `input_date` untuk ekspresi `EXTRACT(...)`. Artinya setiap `getCapaianBulanan()` melakukan sequential scan terhadap semua rows untuk `mapping_id` tersebut.

**Fix:** Ganti ke date range — dapat menggunakan index `UNIQUE(mapping_id, input_date)`:
```php
->where('input_date', '>=', Carbon::create($tahun, $bulan, 1)->startOfMonth())
->where('input_date', '<', Carbon::create($tahun, $bulan, 1)->addMonth()->startOfMonth())
```

Berlaku juga di seluruh file yang menggunakan `whereMonth`/`whereYear` pada `input_date`.

---

### 🟠 HIGH

#### H1 — `getCapaianBulanan()` loads mapping inside cache closure (redundant with caller)

**File:** `app/Services/LaporanService.php:28–31`

```php
return Cache::remember($key, ..., function () use ($mappingId, ...) {
    $mapping = IndicatorUnitMapping::with('bookIndicator')->findOrFail($mappingId); // ← query
    ...
});
```

Di `BaseLaporanRs::submit()` dan `LaporanUnit::submit()`, mapping sudah di-eager-load via:
```php
$bookIndicators = BookIndicator::with(['indicator', 'mappings.unit'])->get();
// bi->mappings sudah termuat di memori
```

Namun `getCapaianBulanan()` tidak menerima mapping yang sudah ada — selalu query ulang dari DB (atau cache Redis).

**Dampak:** Untuk LaporanRS Tahunan, 20 indikator × 5 mapping per indikator × 12 bulan = 1200 panggilan `getCapaianBulanan()`. Cold cache: **1200 mapping queries + 1200 daily_inputs queries = 2400 queries**.

**Fix jangka pendek:** Cache snapshot mapping (target, target_type) terpisah dengan TTL lebih panjang:
```php
$snapshot = Cache::remember("mapping:snapshot:{$mappingId}", now()->addHours(1), fn() =>
    IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
        ->with('bookIndicator')
        ->findOrFail($mappingId)
        ->bookIndicator
        ->snapshot_data ?? []
);
```

**Fix jangka panjang:** Tambah method `getCapaianBulananBulk(array $mappingIds, int $tahun, int $bulan)` yang load semua daily_inputs sekaligus dengan `whereIn('mapping_id', $mappingIds)`, lalu distribute ke cache per-mapping.

---

#### H2 — `getAgregatTriwulan()` double-load mapping

**File:** `app/Services/LaporanService.php:141–144`

```php
return Cache::remember($key, ..., function () use ($mappingId, ...) {
    // Panggil getCapaianBulanan 3x (tiap bulan loads mapping sendiri)
    $capaians = collect(range(...))
        ->map(fn ($bulan) => $this->getCapaianBulanan($mappingId, $tahun, $bulan));

    // Lalu load mapping LAGI untuk baca target/target_type
    $mapping = IndicatorUnitMapping::with('bookIndicator')->findOrFail($mappingId); // ← redundant
    $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
```

Mapping sudah dimuat di dalam `getCapaianBulanan()` (dalam closure-nya atau cachenya). Tapi `getAgregatTriwulan()` tidak bisa mengakses hasilnya → load ulang.

**Fix:** Cache snapshot mapping terpisah (sama dengan H1). Atau: ambil target/target_type dari hasil `getCapaianBulanan()` yang sudah ada (tapi method saat ini tidak mengekspos snapshot secara eksplisit di return value-nya).

---

### 🟡 MEDIUM

#### M1 — Missing index: `submission_periods (unit_id, period_month, period_year)`

**File:** `database/migrations/2026_04_18_100008_create_submission_periods_table.php`

Unique index yang ada: `(book_id, unit_id, period_month, period_year)`.

Query paling sering di `DailyInputForm::loadData()` dan `::save()`:
```sql
WHERE unit_id = ? AND period_month = ? AND period_year = ?
-- book_id sebagai kolom pertama di index → tidak dapat dipakai
```

**Fix:** Tambah migration baru dengan index:
```php
$table->index(['unit_id', 'period_month', 'period_year']);
```

---

#### M2 — Missing index: `indicator_unit_mappings (unit_id)`

**File:** `database/migrations/2026_04_18_100006_create_indicator_unit_mappings_table.php`

Unique index yang ada: `(book_indicator_id, unit_id)`.

Query paling sering: `WHERE unit_id = ?` — tidak bisa menggunakan unique index karena `book_indicator_id` sebagai kolom pertama.

Lokasi: `MonitoringPengisian.php` L2/L3, `LaporanUnit::submit()`, `DailyInputForm`, `InvalidateLaporanCacheListener`.

**Fix:**
```php
$table->index('unit_id');
```

---

#### M3 — `DailyInputForm` per-component period + input query (2 queries × N indicators)

**File:** `app/Livewire/Unit/DailyInputForm.php:37–56`

Jika halaman input harian menampilkan 15 indikator → 15 instance `DailyInputForm` → masing-masing `mount()` memanggil `loadData()`:
- 15× `SubmissionPeriod::where(...)->first()`
- 15× `DailyInput::where(...)->first()`

**= 30 queries** untuk satu halaman input harian.

**Fix:** Lifted state — parent component/page pre-loads satu `SubmissionPeriod` query dan satu `DailyInput::whereIn('mapping_id', $mappingIds)->where('input_date', $date)->get()`. Inject ke child via property.

---

#### M4 — `InvalidateLaporanCacheListener` loads mapping on every save

**File:** `app/Listeners/InvalidateLaporanCacheListener.php:14–21`

```php
$mapping = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
    ->with('bookIndicator')
    ->find($mappingId);
```

Setiap kali `DailyInput::saved()` terpicu (termasuk mass-import), listener ini query 1 mapping. Untuk admin edit satu hari = 1 extra query. Untuk `GeneratePdsaRecordsJob` yang touch banyak daily inputs = banyak listener invocations.

**Fix:** Simpan `unit_id` dan `book_indicator_id` langsung di `DailyInput` model (denormalisasi), atau emit event dengan data yang sudah lengkap dari observer sehingga listener tidak perlu query DB lagi.

---

#### M5 — Cache key tidak ada namespace (collision risk)

**File:** `app/Services/LaporanService.php:25`, `app/Listeners/InvalidateLaporanCacheListener.php`

```php
$key = "capaian:{$mappingId}:{$tahun}:{$bulan}";
```

Jika Redis dipakai bersama beberapa environment (staging + production, atau dua app RS berbeda), keys bisa bertabrakan.

**Fix:** Prefix dengan app name atau gunakan tagged cache:
```php
$key = config('app.name') . ":capaian:{$mappingId}:{$tahun}:{$bulan}";
// atau
Cache::tags(['laporan', "mapping:{$mappingId}"])->remember($key, ...);
```

Tags juga memudahkan bulk invalidation: `Cache::tags(['laporan'])->flush()` daripada forget satu-satu.

---

---

## Horizon Queue Architecture

### 🔴 CRITICAL

#### Q1 — Generate & Lock jobs di-KILL sebelum selesai (timeout mismatch)

**File:** `config/horizon.php`, `app/Jobs/GenerateAtlRecordsJob.php`, `app/Jobs/GeneratePdsaRecordsJob.php`, `app/Jobs/LockSubmissionPeriodsJob.php`

Ketiga job tidak memanggil `$this->onQueue()` → masuk ke `default` queue → supervisor `timeout: 60`.

Tanpa job-level `$timeout` (belum diset, ADR-020 belum dieksekusi), supervisor timeout yang berlaku:

| Job | Butuh | Dapat | Hasil |
|-----|-------|-------|-------|
| `GenerateAtlRecordsJob` | 300s | 60s | Di-kill, silent failure |
| `GeneratePdsaRecordsJob` | 300s | 60s | Di-kill, silent failure |
| `LockSubmissionPeriodsJob` | 120s | 60s | Di-kill, periode tidak terkunci |

**Catatan:** Jika ADR-020 dieksekusi (job-level `$timeout` ditambah), job-level override supervisor → problem solved. Tapi saat ini ADR-020 belum dieksekusi → ini bug aktif.

**Fix segera:** Pindahkan ke `low` queue (timeout: 300s) sambil menunggu ADR-020 dieksekusi:
```php
// GenerateAtlRecordsJob, GeneratePdsaRecordsJob, LockSubmissionPeriodsJob
public function __construct()
{
    $this->onQueue('low');
}
```

**Fix permanen:** Eksekusi ADR-020 (tambah `$timeout` di job level) + pertimbangkan queue terpisah (lihat Q3).

---

#### Q2 — Tidak ada export spam guard di application layer

**File:** `app/Filament/Admin/Pages/BaseLaporanRs.php:98–104`, `app/Filament/Unit/Pages/LaporanUnit.php:75–79`

Tidak ada cek sebelum dispatch export job. User bisa klik Export berkali-kali → multiple jobs antri di `low` queue → `maxProcesses: 3` berarti 3 Gotenberg calls sekaligus per user.

**Fix:** Guard di action sebelum dispatch (akan natural tersedia setelah ADR-018 `exports` table diimplementasi):
```php
->action(function () {
    $hasProcessing = Export::where('user_id', auth()->id())
        ->where('status', 'processing')
        ->exists();

    if ($hasProcessing) {
        Notification::make()
            ->title('Export sedang diproses')
            ->body('Tunggu export sebelumnya selesai sebelum memulai yang baru.')
            ->warning()
            ->send();
        return;
    }
    // dispatch job...
})
```

---

### 🟠 HIGH

#### Q3 — Tidak ada queue isolation: WA, Generate, Lock bersaing di default

**File:** `config/horizon.php`

Semua job non-export campur di `default` queue:
- `SendWaMessageJob` (cepat, volume tinggi saat reminder)
- `CheckWaScheduleJob`
- `GenerateAtlRecordsJob` (lambat, 300s)
- `GeneratePdsaRecordsJob` (lambat, 300s)
- `LockSubmissionPeriodsJob` (kritis, time-sensitive)

Jika ada burst WA jobs (misal: reminder ke 20 unit sekaligus) → `LockSubmissionPeriodsJob` antri di belakang → periode tidak terkunci tepat waktu.

**Rekomendasi queue structure:**

```php
// config/horizon.php — defaults
'supervisor-1' => [
    'queue' => ['default'],
    'timeout' => 60,
    'maxProcesses' => 5,
],
'supervisor-exports' => [
    'queue' => ['exports'],    // rename dari 'low'
    'timeout' => 180,          // 60s buffer di atas max job timeout (120s)
    'tries' => 1,              // job-level override anyway
    'maxProcesses' => 2,       // max 2 Gotenberg concurrent — lebih konservatif
    'memory' => 256,
],
'supervisor-scheduled' => [
    'queue' => ['scheduled'],  // Generate + Lock jobs
    'timeout' => 360,          // buffer di atas 300s
    'tries' => 1,
    'maxProcesses' => 2,
    'memory' => 256,
],
'supervisor-wa' => [
    'queue' => ['wa'],
    'timeout' => 30,
    'tries' => 3,
    'maxProcesses' => 3,       // throttle concurrent Fonnte calls
    'memory' => 64,
],
```

Mapping job ke queue:
```php
// ExportLaporanPdfJob, ExportLaporanExcelJob, ExportPdsaPdfJob
$this->onQueue('exports');

// GenerateAtlRecordsJob, GeneratePdsaRecordsJob, LockSubmissionPeriodsJob
$this->onQueue('scheduled');

// SendWaMessageJob, CheckWaScheduleJob
$this->onQueue('wa');
```

---

### 🔴 CRITICAL

#### Q7 — `GenerateAtlRecordsJob` dan `GeneratePdsaRecordsJob`: exact-day check = single point of failure

**File:** `app/Jobs/GenerateAtlRecordsJob.php:49–51`, `app/Jobs/GeneratePdsaRecordsJob.php`

Kedua job cek apakah hari ini persis sama dengan cutoff date:
```php
// GenerateAtlRecordsJob.php
if (!$now->isSameDay($cutoffDate)) {
    return; // keluar tanpa aksi
}
```

Jika job **gagal** pada hari cutoff (timeout Q1, exception, Gotenberg down, dll):
- ATL tidak ter-generate untuk bulan itu
- Tries = 1 (ADR-020) → tidak ada retry otomatis
- Job besok langsung `return` → window terlewat
- **Unit harus tunggu bulan depan**

Untuk `GeneratePdsaRecordsJob`: jika gagal pada hari pertama triwulan baru → **tidak ada PDSA ter-generate selama 3 bulan**.

**Fix:** Ubah exact-day ke window 3 hari. Aman karena kedua job sudah idempotent (`firstOrCreate` + `catch UniqueConstraintViolationException`):

```php
// Bukan:
if (!$now->isSameDay($cutoffDate)) return;

// Tapi:
$windowEnd = $cutoffDate->copy()->addDays(3);
if ($now->lt($cutoffDate) || $now->gt($windowEnd)) {
    return;
}
// Idempotent — runs multiple times dalam window, firstOrCreate handle duplikat
```

---

### 🟡 MEDIUM

#### Q4 — `supervisor-1.tries: 1` tidak berpengaruh tapi misleading

**File:** `config/horizon.php`

Supervisor `tries: 1` di `defaults` terlihat seperti override global, padahal job-level `$tries`/`#[Tries]` mengoverride supervisor `tries` di Laravel. Saat ini hanya `SendWaMessageJob` yang set `$tries = 3` — job lain tidak set, jadi memang dapat `tries: 1` dari supervisor (sesuai ADR-020 untuk Generate/Lock jobs). Tapi ini implisit dan tidak terdokumentasi.

**Fix:** Eksplisit set `$tries` di semua job (ADR-020), hapus `tries` dari supervisor config agar tidak ada ambiguitas.

---

#### Q5 — `memory_limit: 64` terlalu kecil untuk Horizon master

**File:** `config/horizon.php:98`

`memory_limit: 64` adalah limit Horizon master process. Dengan 10+ worker processes di production, master bisa OOM-restart saat load tinggi, menyebabkan semua worker restart sekaligus.

**Fix:** Naikkan ke 128:
```php
'memory_limit' => 128,
```

---

### 🟢 LOW

#### Q6 — `exports` queue saat ini bernama `low` — semantik tidak jelas

---

#### Q8 — `horizon:snapshot` tidak dijadwalkan

**File:** `routes/console.php`

Horizon metrics graph (throughput, wait time, job duration) membutuhkan `horizon:snapshot` dijalankan secara periodik. Tanpa ini, grafik di Horizon dashboard selalu kosong — admin tidak bisa lihat tren performa queue.

**Fix:**
```php
Schedule::command('horizon:snapshot')->everyFiveMinutes();
```

**File:** `config/horizon.php`, beberapa job yang call `$this->onQueue('low')`

Nama `low` mengimplikasikan prioritas rendah, padahal export jobs adalah user-facing (user menunggu hasilnya). Nama seharusnya mencerminkan tipe job, bukan prioritas abstrak.

**Fix:** Rename ke `exports` saat refactor queue structure (Q3).

---

### Ringkasan Queue Issues

| ID | Severity | Dampak |
|----|----------|--------|
| Q1 | Critical | Generate/Lock jobs di-kill di 60s → silent failure |
| Q2 | Critical | User bisa spam export → Gotenberg overload |
| Q7 | Critical | Generate jobs exact-day check → single point of failure, window terlewat jika gagal |
| Q3 | High | WA burst delay Lock job → periode tidak terkunci tepat waktu |
| Q4 | Medium | Misleading config, tapi fungsional OK |
| Q5 | Medium | Horizon master OOM restart saat load tinggi |
| Q6 | Low | Nama queue tidak semantik |
| Q8 | Low | `horizon:snapshot` tidak dijadwalkan → grafik metrics kosong |

---

### 🟢 LOW

#### L1 — `graceDays` query tanpa cache

**File:** `app/Livewire/Admin/MonitoringPengisian.php:42–44`

```php
#[Computed]
public function graceDays(): int
{
    return (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;
}
```

`#[Computed]` di Livewire v4 hanya cache dalam satu request/render. Setiap render baru (navigasi bulan, dsb.) = 1 query ke `settings`. Nilai ini berubah sangat jarang.

**Fix:**
```php
return (int) Cache::remember('setting:grace_period_days', now()->addHour(), fn() =>
    Setting::where('key', 'grace_period_days')->value('value') ?: 5
);
```

---

#### L2 — `selectedUnitName` fires separate query

**File:** `app/Livewire/Admin/MonitoringPengisian.php:232–235`

```php
#[Computed]
public function selectedUnitName(): string
{
    return Unit::find($this->selectedUnitId)?->name ?? '';
}
```

Saat di L2/L3/L4, ini query `units` padahal unit sudah termuat di `unitStats` collection.

**Fix:** Cari dari `$this->unitStats->firstWhere('unit.id', $this->selectedUnitId)['unit']->name ?? ''`.

---

#### L3 — `getCapaianBulananUnit` outer cache wraps inner caches (redundant)

**File:** `app/Services/LaporanService.php:70–83`

Outer cache wraps `getCapaianBulanan` calls yang masing-masing punya inner cache sendiri. Hasilnya ada 2 level cache untuk data yang sama. Ketika outer cache miss tapi inner cache hit → inner calls sangat cepat, tapi outer masih re-compute collection. Ketika outer cache hit → inner cache tidak disentuh.

Fungsional dan benar, tapi duplikasi cache layer yang tidak perlu. Outer cache bisa dihapus — inner per-mapping cache sudah cukup.

---

## Dependency & Operational Issues

### 🟠 DEP1 — `maatwebsite/excel: "^3.1"` — versi tidak supported di Laravel 13

**File:** `composer.json:13`

Laravel Excel v3 tidak officially support Laravel 13. Laravel Excel v4 adalah versi yang support Laravel 10+. Menjalankan v3 di Laravel 13 berisiko compatibility break pada minor/patch update Laravel.

**Fix:** `"maatwebsite/excel": "^4.0"`. Breaking changes ada (namespace, facade), tapi API export sebagian besar kompatibel.

---

### 🟡 DEP2 — `spatie/laravel-permission: "^6.0"` di `composer.json` tapi CLAUDE.md bilang v7

**File:** `composer.json:16`

CLAUDE.md section "Spatie Laravel Permission v7" menyatakan sudah upgrade ke v7, tapi `composer.json` masih pin `^6.0`. Salah satu dari keduanya tidak akurat.

**Fix:** Verifikasi versi aktual di `composer.lock`. Sinkronkan `composer.json` dan CLAUDE.md.

---

### 🟠 OPS1 — `activity_log` tidak di-prune → disk + query bottleneck jangka panjang

**File:** `routes/console.php`

`DailyInput::logAll()->logOnlyDirty()` = 1-2 log entry per input harian. Estimasi: 20 unit × 20 indikator × 365 hari = **~146.000 entries/tahun** hanya dari satu model. Tanpa pruning, query ke `activity_log` (untuk Audit Log page) makin lambat setiap tahun.

Spatie Activitylog punya `artisan activitylog:clean` tapi tidak dijadwalkan.

**Fix:**
```php
// routes/console.php
Schedule::command('activitylog:clean --days=365')->monthly();
```

---

### 🟡 OPS2 — `notifications` table tidak di-prune

**File:** `routes/console.php`

Filament database notifications (`sendToDatabase()`) tidak pernah dihapus. Setiap bell notification = 1 row. Tidak se-kritis activity_log, tapi perlu cleanup rutin.

**Fix:**
```php
Schedule::command('model:prune', ['--model' => [DatabaseNotification::class]])->weekly();
```

---

### 🟠 OPS3 — `LOG_LEVEL=debug` + `LOG_STACK=single` default di `.env.example`

**File:** `.env.example:19,21`

Fresh install: `LOG_LEVEL=debug` → SQL queries, request data, full stack traces ter-log. `LOG_STACK=single` → satu file tanpa rotation → disk penuh = aplikasi crash tanpa alerting.

**Fix `.env.example`:**
```bash
LOG_LEVEL=warning      # dev override ke debug manual
LOG_STACK=daily        # rotation otomatis
LOG_DAILY_DAYS=30
```

---

## Ringkasan Severity & Estimasi Dampak

| ID | Severity | File | Dampak Query |
|----|----------|------|-------------|
| C1 | Critical | MonitoringPengisian.php:55–131 | 42 → 4 queries (L1 render) |
| C2 | Critical | LaporanService.php:33–37, MonitoringPengisian.php:159,341 | Index miss → seq scan semua baris |
| H1 | High | LaporanService.php:28–31 | 2400 → ~1200 queries (cold, Tahunan RS) |
| H2 | High | LaporanService.php:141–144 | -1 query per `getAgregatTriwulan()` cold call |
| M1 | Medium | migration:submission_periods | Seq scan → index scan per DailyInput save |
| M2 | Medium | migration:indicator_unit_mappings | Seq scan → index scan per unit filter |
| M3 | Medium | DailyInputForm.php:37–56 | 30 → 2 queries per input harian page |
| M4 | Medium | InvalidateLaporanCacheListener.php:14 | -1 query per DailyInput save |
| M5 | Medium | LaporanService.php:25 | Cache namespace / bulk invalidation |
| L1 | Low | MonitoringPengisian.php:42 | -1 query per monitoring render |
| L2 | Low | MonitoringPengisian.php:232 | -1 query per L2/L3/L4 transition |
| L3 | Low | LaporanService.php:70 | Code clarity, no perf impact |

---

## Keputusan Implementasi

### Prioritas Tinggi — Eksekusi Segera

1. **Q7** — Ubah exact-day check ke window 3 hari di GenerateAtl/PdsaRecordsJob
2. **Q1** — Pindahkan Generate/Lock jobs ke `low` queue (fix sementara sambil tunggu ADR-020)
3. **C2** — Ganti `whereMonth`/`whereYear` ke date range di seluruh codebase
4. **M1, M2** — Tambah migration untuk missing indexes
5. **C1** — Batch queries di `unitStats()`
6. **OPS3** — Fix `LOG_LEVEL` dan `LOG_STACK` di `.env.example`
7. **OPS1** — Schedule `activitylog:clean` + `horizon:snapshot` (Q8) di `routes/console.php`

### Prioritas Menengah

8. **Q2** — Export spam guard (natural setelah ADR-018 `exports` table)
9. **Q3** — Queue isolation: pisah `exports`, `scheduled`, `wa` queue
10. **H1** — Cache mapping snapshot terpisah (TTL 1 jam)
11. **H2** — Hilangkan redundant mapping load di `getAgregatTriwulan()`
12. **M3** — Lifted state untuk period check di DailyInputForm
13. **M5** — Namespace cache keys
14. **Q5** — Naikkan `memory_limit` ke 128
15. **DEP1** — Upgrade Laravel Excel ke ^4.0
16. **OPS2** — Schedule `notifications` prune weekly

### Prioritas Rendah

17. **L1, L2** — Cache `graceDays`, pakai `unitStats` untuk unit name
18. **L3** — Hapus outer cache `getCapaianBulananUnit` (opsional)
19. **M4** — Denormalisasi `unit_id` ke `daily_inputs` untuk skip listener query
20. **Q4, Q6** — Cleanup Horizon config semantik
21. **DEP2** — Sinkronkan versi spatie-permission di composer.json dan CLAUDE.md

---

## Yang Sudah Baik

| Aspek | Kondisi |
|-------|---------|
| Cache per (mappingId, tahun, bulan) | ✅ Granular dan tepat |
| Cache invalidation via Observer → Event → Listener | ✅ Event-driven, sesuai ADR-008 |
| Eager loading `with(['indicator', 'mappings.unit'])` di LaporanRS | ✅ Tidak ada N+1 di relasi navigasi |
| `getCapaianBulananRS()` pakai inner cache calls | ✅ Reuse per-mapping cache |
| `UNIQUE(mapping_id, input_date)` index | ✅ Ada, tapi tidak dimanfaatkan optimal (C2) |
| `#[Computed]` Livewire untuk expensive properties | ✅ Tidak re-compute per wire interaction |

---

## Komponen yang Perlu Diubah

| Komponen | Perubahan |
|----------|-----------|
| `config/horizon.php` | Q1 fix sementara → pindah ke low; Q3: tambah supervisor-exports/scheduled/wa; Q5: memory_limit 128 |
| `app/Jobs/GenerateAtlRecordsJob.php` | Q1: `$this->onQueue('low')` sementara, lalu 'scheduled' setelah Q3 |
| `app/Jobs/GeneratePdsaRecordsJob.php` | Q1: sama |
| `app/Jobs/LockSubmissionPeriodsJob.php` | Q1: sama |
| `app/Jobs/ExportLaporanPdfJob.php` | Q3: ganti `onQueue('low')` → `onQueue('exports')` |
| `app/Jobs/ExportLaporanExcelJob.php` | Q3: sama |
| `app/Jobs/ExportPdsaPdfJob.php` | Q3: sama |
| `app/Jobs/SendWaMessageJob.php` | Q3: `$this->onQueue('wa')` |
| `app/Jobs/CheckWaScheduleJob.php` | Q3: `$this->onQueue('wa')` |
| Action export di `BaseLaporanRs.php` dan `LaporanUnit.php` | Q2: guard cek `exports.status = processing` sebelum dispatch |
| `app/Livewire/Admin/MonitoringPengisian.php` | C1: batch unitStats queries; L1: cache graceDays; L2: unit name dari collection |
| `app/Services/LaporanService.php` | C2: date range; H1: cache snapshot; H2: hapus redundant load; M5: namespace key; L3: hapus outer cache |
| `app/Livewire/Unit/DailyInputForm.php` | M3: lifted period check ke parent |
| `app/Listeners/InvalidateLaporanCacheListener.php` | M4: skip mapping load jika data tersedia di event |
| Migration baru | M1: index submission_periods; M2: index indicator_unit_mappings |
| Semua file yang pakai `whereMonth`/`whereYear` pada `input_date` | C2: date range query |
