# ADR-008 — Prinsip-Prinsip Software Engineering SIMUTU
**Tanggal:** 2026-03-21
**Status:** Accepted

---

## Konteks

Sesi konsultasi arsitektur yang membahas sistem export laporan, concurrency control, dan scalability menghasilkan kesepakatan prinsip-prinsip rekayasa perangkat lunak yang akan menjadi panduan implementasi SIMUTU. Prinsip-prinsip ini lahir bukan dari teori abstrak, melainkan dari pertanyaan-pertanyaan konkret yang muncul saat merancang fitur: *"Di mana query SUM(N)/SUM(D) ditulis?"*, *"Siapa yang bertanggung jawab invalidate cache?"*, *"Apakah kita perlu lock data saat user export?"*

Dokumen ini menjadi kontrak teknis antar anggota tim. Melanggar prinsip ini harus disertai justifikasi yang didokumentasikan.

---

## Prinsip-Prinsip

---

### 1. Single Source of Truth (SSOT)

Setiap potongan data atau logika perhitungan hanya boleh memiliki **satu tempat otoritatif**. Consumer boleh banyak, tapi sumbernya harus satu.

**Contoh konkret — Perhitungan Capaian:**

Nilai capaian indikator dihitung dengan formula `SUM(N) / SUM(D) × 100`. Formula ini **dipakai di banyak tempat**: halaman Laporan Unit, file Excel export, Dashboard Admin (KPI card + tabel bermasalah + ranking), dan Figura Mutu.

Pola yang dilarang:
```
❌ LaporanPage::mount() → query SUM(N)/SUM(D) langsung
❌ ExportLaporanExcelJob::handle() → query SUM(N)/SUM(D) lagi
❌ DashboardWidget::getData() → query SUM(N)/SUM(D) lagi
```

Pola yang diwajibkan:
```
✅ LaporanPage         → LaporanService::getCapaianBulanan()
✅ ExportLaporanExcelJob → LaporanService::getCapaianBulanan()
✅ DashboardWidget     → LaporanService::getCapaianBulanan()
```

**Implikasi database:** Kolom `result` (capaian_persen) tidak disimpan di tabel `daily_inputs` — ini adalah derived data yang selalu diturunkan dari `numerator_value` dan `denominator_value`. Menyimpannya berarti ada dua "sumber kebenaran" yang bisa tidak sinkron.

**Implikasi lain:** Nilai capaian di halaman web, di file PDF, dan di file Excel dijamin selalu identik karena memanggil method yang sama dengan query yang sama.

---

### 2. Separation of Concerns (SoC)

Setiap layer kode punya **satu tanggung jawab yang jelas**. Tidak boleh ada layer yang mengerjakan urusan layer lain.

**Pembagian yang disepakati untuk SIMUTU:**

| Layer | Tanggung Jawab | Tidak Boleh |
|-------|----------------|-------------|
| **Filament Resource / Page** | Menerima input user, memanggil service, mengembalikan response | Query DB langsung, kalkulasi bisnis |
| **Service Layer** (`LaporanService`, dll.) | Logika bisnis, perhitungan domain, orkestrasi | Akses `$request` atau session langsung |
| **Eloquent Model** | Interaksi DB, relasi, scope, accessor | Logika bisnis, HTTP concern |
| **Blade / Livewire Component** | Presentasi dan interaktivitas UI | Query DB, kalkulasi |
| **Job** (`ExportLaporanExcelJob`) | Eksekusi task background, memanggil service | Logika bisnis inline |

**Anti-pattern yang harus dihindari — Fat Controller:**
```php
// ❌ FAT — semua di satu tempat
public function export(Request $request)
{
    $data = DailyInput::whereMonth('input_date', $request->bulan)
        ->whereYear('input_date', $request->tahun)
        ->where('unit_id', $request->unit_id)
        ->get()
        ->groupBy('mapping_id')
        ->map(fn($rows) => $rows->sum('numerator_value') / $rows->sum('denominator_value') * 100);

    return Excel::download(new LaporanExport($data), 'laporan.xlsx');
}
```

```php
// ✅ THIN — tiap layer punya satu urusan
public function export(ExportLaporanRequest $request)
{
    ExportLaporanExcelJob::dispatch($request->validated());
    return response()->json(['message' => 'Export sedang diproses']);
}
```

---

### 3. Service Layer sebagai Implementasi SSOT

Logika bisnis yang **kompleks** atau yang **dipanggil dari lebih dari satu tempat** harus dibungkus dalam dedicated Service class.

**Method minimum yang harus ada di `LaporanService`:**

```php
// Signature yang disepakati
public function getCapaianBulanan(int $mappingId, int $tahun, int $bulan): array
// Returns: ['total_n' => ..., 'total_d' => ..., 'capaian_persen' => ..., 'status' => 'Tercapai'|'Tidak Tercapai']

public function getCapaianBulananUnit(int $unitId, int $tahun, int $bulan): Collection
// Returns: Collection of getCapaianBulanan per mapping untuk unit tersebut

public function getCapaianBulananRS(int $bookId, int $tahun, int $bulan): array
// Returns: AVG capaian semua mapping yang punya data di bulan tersebut

public function getAgregatTriwulan(int $mappingId, int $tahun, int $triwulan): array
// Returns: ['total_n' => ..., 'total_d' => ..., 'capaian_persen' => ..., 'status' => 'Tercapai'|'Tidak Tercapai']
// Formula: AVG(capaian bulanan tiap bulan dalam triwulan) — sesuai ADR-012 contoh Q1
// Helper: triwulan 1=Jan-Mar, 2=Apr-Jun, 3=Jul-Sep, 4=Okt-Des
// Dipakai oleh: PdsaService (deteksi trigger), Laporan RS (agregat triwulan)
```

**Cache wrapper yang diwajibkan di dalam service:**
```php
public function getCapaianBulanan(int $mappingId, int $tahun, int $bulan): array
{
    $key = "capaian:{$mappingId}:{$tahun}:{$bulan}";
    return Cache::remember($key, now()->addMinutes(15), function () use ($mappingId, $tahun, $bulan) {
        // WHERE denominator_value > 0 — mengecualikan hari N=0,D=0 (tidak ada pasien)
        // ADR-011: N=0,D=0 adalah data valid, bukan kosong, tapi tidak ikut kalkulasi
        $result = DailyInput::where('mapping_id', $mappingId)
            ->whereMonth('input_date', $bulan)
            ->whereYear('input_date', $tahun)
            ->where('denominator_value', '>', 0)
            ->selectRaw('SUM(numerator_value) as total_n, SUM(denominator_value) as total_d')
            ->first();
        // ... dst
    });
}
```

**Format cache key yang disepakati:**
```
capaian:{mappingId}:{tahun}:{bulan}                    → per mapping per bulan
capaian:unit:{unitId}:{tahun}:{bulan}                  → agregat per unit
capaian:rs:{bookId}:{tahun}:{bulan}                    → agregat RS
monitoring:progress:{unitId}:{tahun}:{bulan}           → progress pengisian harian
capaian:triwulan:{mappingId}:{tahun}:{triwulan}        → per mapping per triwulan (1–4)
capaian:semester:{mappingId}:{tahun}:{semester}        → per mapping per semester (1–2)
capaian:tahunan:{mappingId}:{tahun}                    → per mapping full year
pdsa:pending:{unitId}                                  → count PDSA pending per unit (TTL 5 menit)
atl:pending:{unitId}                                   -> count A&TL pending per unit (TTL 5 menit)
```

> **Triwulan helper:** bulan 1-3=Q1, 4-6=Q2, 7-9=Q3, 10-12=Q4 → `ceil($bulan / 3)`
> **Semester helper:** bulan 1-6=S1, 7-12=S2 → `$bulan <= 6 ? 1 : 2`

Jika ada kebutuhan cache baru, tambahkan format di ADR ini sebelum implementasi.

---

### 4. Event-Driven Cache Invalidation

Cache invalidation **tidak boleh ditulis secara tersebar** di berbagai controller atau method. Harus terpusat via Eloquent Observer + Laravel Event/Listener.

**Alur yang diwajibkan:**

```
DailyInput::saved() / updated() / deleted()
    ↓
DailyInputObserver::saved()
    ↓
dispatch(new DailyInputChanged($dailyInput))
    ↓
InvalidateLaporanCacheListener::handle()
    → Cache::forget("capaian:{$mappingId}:{$tahun}:{$bulan}")
    → Cache::forget("capaian:unit:{$unitId}:{$tahun}:{$bulan}")
    → Cache::forget("capaian:rs:{$bookId}:{$tahun}:{$bulan}")
    → Cache::forget("monitoring:progress:{$unitId}:{$tahun}:{$bulan}")
```

**Yang dilarang:**
```php
// ❌ Cache::forget() tersebar di banyak tempat
class DailyInputController {
    public function store() {
        // ...simpan data...
        Cache::forget("capaian:{$mappingId}:..."); // ❌ jangan di sini
    }
}
```

**Keuntungan arsitektur ini:** Menambahkan cache baru di masa depan cukup dengan menambahkan `Cache::forget()` di `InvalidateLaporanCacheListener` — tanpa menyentuh logika penyimpanan data sama sekali. Logika bisnis (input data) dan logika infrastruktur (invalidate cache) tidak saling tahu satu sama lain.

---

### 5. Open/Closed Principle untuk Kalkulasi Indikator

Logika perhitungan capaian harus **terbuka untuk ekstensi** tapi **tertutup untuk modifikasi**.

**Konteks:** V1 SIMUTU menggunakan satu formula: `SUM(N) / SUM(D) × 100` (rate/proporsi). Namun data RS nyata bisa punya indikator dengan formula berbeda di masa depan:
- **Sentinel event** — target = 0 kejadian (contoh: Angka Kematian Ibu). Formula bukan rate, tapi count absolut.
- **Ratio** — perbandingan dua denominator yang berbeda
- **Index** — komposit dari beberapa sub-indikator

**Solusi yang disepakati:** Rancang interface `CalculationStrategy` sejak awal meski v1 hanya punya satu concrete implementation.

```php
interface CalculationStrategy
{
    public function calculate(Collection $dailyInputs): float;
    public function isAchieved(float $result, float $target, string $targetType): bool;
}

class RateCalculation implements CalculationStrategy
{
    public function calculate(Collection $dailyInputs): float
    {
        $totalN = $dailyInputs->sum('numerator_value');
        $totalD = $dailyInputs->sum('denominator_value');
        if ($totalD === 0.0) throw new DenominatorZeroException(...);
        return $totalN / $totalD * 100;
    }

    public function isAchieved(float $result, float $target, string $targetType): bool
    {
        return $targetType === 'maximize' ? $result >= $target : $result <= $target;
    }
}
```

`LaporanService` menggunakan interface, bukan concrete class secara langsung. Menambah formula baru = tambah class baru, tidak mengubah `LaporanService`.

---

### 6. Fail Fast, Fail Loudly untuk Data Medis

Data indikator mutu digunakan untuk **akreditasi KARS** dan pengambilan keputusan klinis. Error yang diam-diam tersembunyi jauh lebih berbahaya dari error yang terlapor dengan jelas.

**Aturan yang disepakati:**

| Kondisi | Perilaku yang Diwajibkan |
|---------|--------------------------|
| `denominator_value = 0` di `daily_inputs` | Blokir di Form Request (`Rule::notIn([0])` pada `denominator_value`) sebelum menyentuh DB |
| `numerator_value > denominator_value` | Blokir di Form Request dengan pesan error eksplisit: *"Numerator tidak boleh lebih besar dari Denominator"* |
| `ExportLaporanExcelJob` gagal di tengah proses | Wrap dalam `DB::transaction()` — jika gagal, tidak ada file partial yang menyesatkan |
| Error di queue job | Log dengan context lengkap: `unit_id`, `periode`, `user_id`, `indicator_id` — bukan hanya stack trace |
| `submission_periods` tidak ditemukan saat input | Throw exception eksplisit, jangan biarkan insert tanpa validasi periode |

**Contoh log yang benar vs salah:**
```php
// ❌ Log tanpa context — tidak berguna saat investigasi
Log::error('Export gagal: ' . $e->getMessage());

// ✅ Log dengan context — bisa langsung diinvestigasi
Log::error('ExportLaporanExcelJob gagal', [
    'unit_id'    => $this->unitId,
    'tahun'      => $this->tahun,
    'bulan'      => $this->bulan,
    'user_id'    => $this->requestedBy,
    'error'      => $e->getMessage(),
    'trace'      => $e->getTraceAsString(),
]);
```

---

### 7. Defensive Programming untuk Input Data

Validasi di frontend (Livewire form) adalah **first line of defense** untuk UX. Tapi bukan satu-satunya. Backend harus memvalidasi ulang secara independen — frontend bisa di-bypass.

**Layer validasi yang diwajibkan untuk `daily_inputs`:**

```
Layer 1 — UI (Livewire real-time):
  → Tampilkan error merah saat numerator > denominator
  → Disable tombol Simpan jika form tidak valid
  → Ini untuk UX, bukan security

Layer 2 — Form Request (StoreDailyInputRequest):
  → Validasi numerator_value, denominator_value (required, numeric, min:0)
  → Validasi numerator_value <= denominator_value
  → Validasi input_date tidak di masa depan
  → Validasi input_date berada dalam periode is_open = true
  → Ini garis pertahanan terakhir sebelum DB

Layer 3 — Database (constraint):
  → Unique constraint (mapping_id, input_date) mencegah duplikasi
  → Ini safety net jika ada race condition
```

**Validasi periode yang harus ada di Form Request:**
```php
// Validasi bahwa periode masih terbuka — HARUS ada di backend, bukan hanya UI
$period = SubmissionPeriod::where('unit_id', $mappingUnit->unit_id)
    ->where('period_month', $request->input_date->month)
    ->where('period_year', $request->input_date->year)
    ->first();

if (!$period || !$period->is_open) {
    throw ValidationException::withMessages([
        'input_date' => 'Periode pengisian untuk tanggal ini sudah ditutup.'
    ]);
}
```

---

### 8. Convention over Configuration

Ikuti konvensi Laravel dan Filament. Jangan melawan framework kecuali ada alasan kuat yang terdokumentasi.

**Konvensi yang wajib diikuti:**

| Konvensi | Contoh Benar | Contoh Salah |
|----------|--------------|--------------|
| Nama Model = singular PascalCase | `DailyInput`, `IndicatorUnitMapping` | `DailyInputs`, `indicator_unit_mapping` |
| Nama tabel = plural snake_case | `daily_inputs`, `indicator_unit_mappings` | `DailyInput`, `indicatorUnitMappings` |
| Nama Job = verb + noun + "Job" | `ExportLaporanExcelJob` | `ExcelExporter`, `JobExport` |
| Nama Event = past tense | `DailyInputChanged`, `PeriodLocked` | `ChangeDailyInput`, `OnPeriodLock` |
| Nama Listener = aksi + noun + "Listener" | `InvalidateLaporanCacheListener` | `CacheInvalidator`, `ListenerCache` |
| Nama Observer = Model + "Observer" | `DailyInputObserver` | `DailyInputWatcher`, `InputObserver` |
| Nama Service = noun + "Service" | `LaporanService`, `PeriodService` | `LaporanManager`, `ServiceLaporan` |

**Aturan dokumentasi pengecualian:** Jika melanggar konvensi Laravel (misalnya custom primary key, non-standard table name, custom route prefix), **wajib didokumentasikan** — minimal komentar di kode, idealnya di ADR atau CLAUDE.md folder.

---

### 9. Keputusan: Tidak Ada Export Locking di V1

**Pertanyaan yang muncul:** Jika User A sedang export Excel laporan Unit IGD bulan Maret, haruskah User B diblokir dari mengedit data yang sama selama export berlangsung?

**Keputusan: TIDAK diperlukan di v1.**

**Analisis per argumen:**

| Argumen | Penjelasan |
|---------|------------|
| **Masalah "file dioper-oper" sudah hilang** | Di dunia Excel manual, satu file dipegang satu orang = concurrency problem nyata. Dengan database, tidak ada "file tunggal" — semua akses lewat transaksi DB terisolasi |
| **Window konflik sangat sempit** | PDF synchronous selesai 1–2 detik. Excel via queue mungkin 5–30 detik. Kemungkinan edit terjadi persis saat export sangat kecil di skala satu RS |
| **PostgreSQL MVCC sudah menangani ini** | `ExportLaporanExcelJob` dibungkus `DB::transaction()` dengan isolation level `REPEATABLE READ`. PostgreSQL menjamin snapshot data konsisten dari awal hingga akhir transaksi — tidak terpengaruh oleh write yang terjadi setelah transaksi dimulai. PostgreSQL MVCC tidak menggunakan undo log terpisah sehingga lebih terprediksi untuk beban read berat seperti export |
| **`submission_periods.is_open` sudah jadi gate** | Setelah H+3, tidak ada yang bisa edit — export setelah deadline sudah dijamin datanya final tanpa perlu locking tambahan |
| **Over-engineering untuk skala RS ini** | Menambah kolom `export_locked_at` + `export_locked_by` + scheduler untuk cleanup stale lock + UI indikator read-only menambah 4+ titik kompleksitas tanpa menyelesaikan masalah nyata |

**Implementasi yang benar untuk Excel job:**
```php
class ExportLaporanExcelJob implements ShouldQueue
{
    public function handle(): void
    {
        DB::transaction(function () {
            // Semua read di dalam transaksi ini menggunakan snapshot
            // yang konsisten — tidak terpengaruh write dari luar
            $data = LaporanService::getCapaianBulanan(...);
            $file = Excel::raw(new LaporanExport($data), Xlsx::class);
            Storage::disk('r2')->put($this->path, $file);
        });
    }
}
```

**Kapan keputusan ini perlu direvisi:** Jika di v2 ada kebutuhan audit trail yang menyatakan "laporan ini di-generate dari data yang difreeze pada waktu X" — barulah perlu mekanisme snapshot eksplisit (bukan locking, tapi point-in-time snapshot yang disimpan).

---

## Audit Implementasi — 2026-05-01

| # | Prinsip | Status | Gap |
|---|---------|--------|-----|
| 1 | SSOT | ⚠️ | `getCapaianBulananRS()` di `LaporanService` adalah dead code dengan formula salah (avg persentase, bukan agregasi N/D). `BaseLaporanRs::submit()` kalkulasi RS-level manual dan benar. Dua implementasi berbeda untuk data yang sama — melanggar SSOT. Harus: hapus `getCapaianBulananRS()` atau fix formulanya dan pakai sebagai SSOT. |
| 2 | SoC | ⚠️ | `buildUnitData()`/`buildRsData()` duplikat di `ExportLaporanExcelJob` dan `ExportLaporanPdfJob` — harusnya di `LaporanService`. Fix via ADR-018. |
| 3 | Service Layer | ✅ | `LaporanService` + `Cache::remember()` ada |
| 4 | Event-Driven Cache | ✅ | Chain lengkap, tidak ada `Cache::forget()` tersebar |
| 5 | Open/Closed | ✅ | Interface + `RateCalculation` + DI binding ada |
| 6 | Fail Fast | ✅ | `DB::transaction()` di export jobs ada |
| 7 | Defensive Programming | ❌ | (a) `StoreDailyInputRequest::authorize()` tidak ada — ownership `mapping_id` tidak dicek. Fix via ADR-010. (b) `DailyInputForm` panggil `method_exists(Auth::user(), 'currentUnitId')` untuk method yang tidak exist → selalu fallback ke `units()->first()`. User multi-unit hanya bisa input ke unit pertama. Harus: tambah `currentUnitId()` di `User` model, atau gunakan session/state untuk track unit aktif. |
| 8 | Convention | ✅ | Semua naming sesuai konvensi |
| 9 | No Export Locking | ✅ | MVCC PostgreSQL diandalkan, tidak ada locking |

---

## Ringkasan Prinsip

| # | Prinsip | Kata Kunci Implementasi |
|---|---------|------------------------|
| 1 | Single Source of Truth | `LaporanService::getCapaianBulanan()` sebagai satu-satunya tempat formula `SUM(N)/SUM(D)` |
| 2 | Separation of Concerns | Filament page tipis, logika bisnis di Service, UI di Blade/Livewire |
| 3 | Service Layer | `LaporanService` dengan `Cache::remember()` bawaan |
| 4 | Event-Driven Cache Invalidation | `DailyInputObserver` → `DailyInputChanged` → `InvalidateLaporanCacheListener` |
| 5 | Open/Closed untuk Kalkulasi | Interface `CalculationStrategy`, v1 implement `RateCalculation` |
| 6 | Fail Fast untuk Data Medis | Blokir N>D & D=0 di Form Request; log job dengan context lengkap |
| 7 | Defensive Programming | Validasi `is_open` di Form Request, bukan hanya di Livewire UI |
| 8 | Convention over Configuration | Ikuti penamaan Laravel — pengecualian harus terdokumentasi |
| 9 | Tidak Ada Export Locking | PostgreSQL MVCC + `DB::transaction()` + `submission_periods.is_open` sudah cukup |

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-001](001-dashboard-admin-design-decisions.md) | Prinsip 1 (SSOT) langsung berlaku di sini: formula Capaian RS harus ada di satu `LaporanService`, bukan dihitung ulang di setiap widget |
| [ADR-002](002-queue-vs-synchronous-operations.md) | Prinsip 6 (Fail Fast) mengatur bagaimana `ExportLaporanExcelJob` harus dibungkus `DB::transaction()` dan log dengan context; Prinsip 9 menjelaskan mengapa queue job tidak membutuhkan export locking |
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Prinsip 7 (Defensive Programming) mengacu langsung ke validasi `input_date` dan `is_open` di `StoreDailyInputRequest` |
| [ADR-005](005-no-rest-api-filament-server-side.md) | Prinsip 2 (SoC) dan Prinsip 8 (Convention) menjelaskan tanggung jawab Filament Page sebagai thin layer |
| [ADR-007](007-mysql-vs-postgresql.md) | Prinsip 9 — PostgreSQL MVCC dan `REPEATABLE READ` adalah justifikasi teknis mengapa export locking tidak diperlukan di level aplikasi |
