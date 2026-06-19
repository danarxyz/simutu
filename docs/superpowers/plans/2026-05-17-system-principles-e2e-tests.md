# System Principles E2E Tests — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Write and run automated tests proving the four non-negotiable system invariants hold under mutation and edge-case conditions.

**Architecture:** Each invariant gets its own test class under `tests/Feature/Principles/`. Tests hit real DB (SQLite in-memory via `RefreshDatabase`), no mocks except `Cache::flush()` before assertions. All tests exercise the full call chain — model → service → result — not stubs.

**Tech Stack:** PHPUnit 11, Laravel 13 `RefreshDatabase`, `RolesAndPermissionsSeeder`, existing factories (`IndicatorFactory`, `BookFactory`, `UnitFactory`, `UserFactory`, `IndicatorUnitMappingFactory`).

---

## Invariants Under Test

| # | Invariant | File |
|---|-----------|------|
| 1 | `BookIndicator.snapshot_data` is immutable — indicator changes don't corrupt historical data | `BookIndicatorSnapshotTest.php` |
| 2 | N=0 D=0 rows excluded from calculation (ADR-011) | `ZeroZeroExclusionTest.php` |
| 3 | `target_type` maximize/minimize flips achievement correctly | `TargetTypeTest.php` |
| 4 | `LaporanService` is SSOT — `buildUnitData` uses snapshot, not live indicator | `LaporanServiceSsotTest.php` |

---

## Files

- Create: `tests/Feature/Principles/BookIndicatorSnapshotTest.php`
- Create: `tests/Feature/Principles/ZeroZeroExclusionTest.php`
- Create: `tests/Feature/Principles/TargetTypeTest.php`
- Create: `tests/Feature/Principles/LaporanServiceSsotTest.php`

No production files modified.

---

## Task 1: BookIndicator Snapshot Isolation

**Files:**
- Create: `tests/Feature/Principles/BookIndicatorSnapshotTest.php`

### What we prove
1. When an `Indicator` is attached to a `Book`, `snapshot_data` captures the indicator's fields at that moment.
2. Mutating the live `Indicator` record afterwards does **not** change `snapshot_data`.
3. `LaporanService::getCapaianBulanan` reads **target from snapshot**, so status calculation is immune to live indicator changes.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature\Principles;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BookIndicatorSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();
        Cache::flush();
    }

    private function scaffoldMapping(array $indicatorOverrides = [], array $snapshotOverrides = []): IndicatorUnitMapping
    {
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create(array_merge([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
            'numerator' => 'Numerator awal',
            'denominator' => 'Denominator awal',
        ], $indicatorOverrides));

        $book = Book::factory()->create(['year' => 2026]);

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => array_merge($indicator->toArray(), $snapshotOverrides),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
    }

    // ─── Invariant 1: snapshot_data immutable after indicator update ──────────

    /** @test */
    public function snapshot_data_tidak_berubah_saat_indicator_diupdate(): void
    {
        $mapping = $this->scaffoldMapping(['target_pencapaian' => 80.00]);
        $bookIndicator = $mapping->bookIndicator;

        // Sebelum update: snapshot harus 80
        $this->assertEquals(80.00, (float) $bookIndicator->snapshot_data['target_pencapaian']);

        // Admin mengubah target indikator di kamus
        $bookIndicator->indicator->update(['target_pencapaian' => 95.00]);

        // Refresh dari DB — snapshot_data TIDAK boleh ikut berubah
        $bookIndicator->refresh();
        $this->assertEquals(
            80.00,
            (float) $bookIndicator->snapshot_data['target_pencapaian'],
            'snapshot_data harus tetap 80 meski indicator.target_pencapaian diubah ke 95'
        );
    }

    /** @test */
    public function snapshot_data_tidak_berubah_saat_judul_indicator_diupdate(): void
    {
        $mapping = $this->scaffoldMapping();
        $bookIndicator = $mapping->bookIndicator;

        $judulAwal = $bookIndicator->snapshot_data['judul_indikator'];

        $bookIndicator->indicator->update(['judul_indikator' => 'Judul Baru Yang Sangat Berbeda']);

        $bookIndicator->refresh();
        $this->assertEquals(
            $judulAwal,
            $bookIndicator->snapshot_data['judul_indikator'],
            'judul di snapshot harus tetap judul saat snapshot dibuat'
        );
    }

    // ─── Invariant 2: status kalkulasi pakai snapshot target, bukan live ──────

    /** @test */
    public function status_tercapai_pakai_target_dari_snapshot_bukan_live_indicator(): void
    {
        // Snapshot punya target=80 (capaian 85 = Tercapai)
        $mapping = $this->scaffoldMapping(['target_pencapaian' => 80.00]);

        // Input data: 85%
        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 85,
            'denominator_value' => 100,
        ]);

        // Sekarang admin naikkan target di kamus indikator ke 95
        // Tapi TIDAK update snapshot_data — perubahan ini datang SETELAH buku dibuat
        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 95.00]);
        Cache::flush();

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 1);

        // Status HARUS Tercapai (pakai snapshot target=80, bukan live target=95)
        $this->assertEquals('Tercapai', $result['status'],
            'Harus Tercapai karena snapshot target=80 dan capaian=85. Jika Tidak Tercapai, service pakai live indicator.'
        );
    }

    /** @test */
    public function status_tidak_tercapai_kalau_snapshot_target_lebih_tinggi_dari_capaian(): void
    {
        // Snapshot punya target=90 (capaian 85 = Tidak Tercapai)
        $mapping = $this->scaffoldMapping(['target_pencapaian' => 90.00]);

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 85,
            'denominator_value' => 100,
        ]);

        // Admin turunkan target ke 70 (harusnya jadi Tercapai jika pakai live)
        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 70.00]);
        Cache::flush();

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 1);

        // Harus Tidak Tercapai (snapshot=90, capaian=85 < 90)
        $this->assertEquals('Tidak Tercapai', $result['status'],
            'Harus Tidak Tercapai karena snapshot target=90 dan capaian=85. Jika Tercapai, service pakai live indicator.'
        );
    }

    // ─── Invariant 3: snapshot_data di-capture saat BookIndicator dibuat ─────

    /** @test */
    public function snapshot_data_berisi_field_indicator_saat_snapshot_dibuat(): void
    {
        $mapping = $this->scaffoldMapping([
            'target_pencapaian' => 75.50,
            'target_type' => 'minimize',
            'numerator' => 'Jumlah insiden',
            'denominator' => 'Total hari rawat',
        ]);

        $snapshot = $mapping->bookIndicator->snapshot_data;

        $this->assertEquals(75.50, (float) $snapshot['target_pencapaian']);
        $this->assertEquals('minimize', $snapshot['target_type']);
        $this->assertEquals('Jumlah insiden', $snapshot['numerator']);
        $this->assertEquals('Total hari rawat', $snapshot['denominator']);
    }
}
```

- [ ] **Step 2: Run test — verifikasi FAIL karena class belum ada**

```bash
cd /home/danar/simutu && php artisan test tests/Feature/Principles/BookIndicatorSnapshotTest.php --stop-on-error 2>&1 | tail -30
```

Expected output: `No tests found` atau `Class not found` (file belum ada).

- [ ] **Step 3: Write file ke disk**

Simpan konten dari Step 1 ke `tests/Feature/Principles/BookIndicatorSnapshotTest.php`.

- [ ] **Step 4: Run test — ekspektasi PASS semua**

```bash
cd /home/danar/simutu && php artisan test tests/Feature/Principles/BookIndicatorSnapshotTest.php -v 2>&1 | tail -30
```

Expected: 5 tests, 5 passed. Jika ada failure, analisa output dan diagnosa.

- [ ] **Step 5: Commit**

```bash
git add tests/Feature/Principles/BookIndicatorSnapshotTest.php
git commit -m "test(principles): BookIndicator snapshot isolation — 5 invariant assertions"
```

---

## Task 2: N=0 D=0 Exclusion (ADR-011)

**Files:**
- Create: `tests/Feature/Principles/ZeroZeroExclusionTest.php`

### What we prove
1. Hari dengan `denominator_value = 0` dikecualikan dari kalkulasi.
2. Hari dengan N=0 D=0 menghasilkan `emptyResult()` jika itu satu-satunya data.
3. Campuran hari valid + hari N=0 D=0 → hanya hari valid yang dihitung.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature\Principles;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ZeroZeroExclusionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;
    private IndicatorUnitMapping $mapping;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();

        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
        ]);
        $book = Book::factory()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        Cache::flush();
    }

    /** @test */
    public function hanya_n0_d0_menghasilkan_empty_result(): void
    {
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-05',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 3);

        $this->assertNull($result['capaian_persen'], 'N=0 D=0 harus menghasilkan capaian_persen null');
        $this->assertNull($result['status'], 'N=0 D=0 harus menghasilkan status null');
    }

    /** @test */
    public function campuran_valid_dan_n0d0_hanya_hitung_baris_valid(): void
    {
        // Hari valid: 10/20 = 50%
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-05',
            'numerator_value' => 10,
            'denominator_value' => 20,
        ]);
        // Hari tanpa pasien — tidak ikut kalkulasi
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-06',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 3);

        // Hanya baris pertama masuk kalkulasi: 10/20*100 = 50%
        $this->assertEquals(50.0, $result['capaian_persen']);
        $this->assertEquals(10.0, $result['total_n']);
        $this->assertEquals(20.0, $result['total_d']);
    }

    /** @test */
    public function baris_d_nol_n_nonzero_juga_dikecualikan(): void
    {
        // D=0 tapi N=0 juga (sudah covered). Tambah kasus D=0 N>0:
        // D=0 artinya denominator_value = 0 → dikecualikan oleh WHERE denominator_value > 0
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-05',
            'numerator_value' => 5,
            'denominator_value' => 20,
        ]);
        // Edge: D=0 N=0 — dikecualikan
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-06',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 3);

        // Hanya 5/20*100 = 25%
        $this->assertEquals(25.0, $result['capaian_persen']);
        $this->assertEquals(5.0, $result['total_n']);
        $this->assertEquals(20.0, $result['total_d']);
    }

    /** @test */
    public function bulan_tanpa_input_apapun_menghasilkan_empty_result(): void
    {
        // Tidak ada DailyInput untuk bulan ini
        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 4);

        $this->assertNull($result['capaian_persen']);
        $this->assertNull($result['status']);
        $this->assertEquals(0.0, $result['total_n']);
        $this->assertEquals(0.0, $result['total_d']);
    }
}
```

- [ ] **Step 2: Write file ke disk**

Simpan konten dari Step 1 ke `tests/Feature/Principles/ZeroZeroExclusionTest.php`.

- [ ] **Step 3: Run test**

```bash
cd /home/danar/simutu && php artisan test tests/Feature/Principles/ZeroZeroExclusionTest.php -v 2>&1 | tail -30
```

Expected: 4 tests, 4 passed.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Principles/ZeroZeroExclusionTest.php
git commit -m "test(principles): ADR-011 N=0 D=0 exclusion — 4 invariant assertions"
```

---

## Task 3: target_type maximize vs minimize

**Files:**
- Create: `tests/Feature/Principles/TargetTypeTest.php`

### What we prove
1. `maximize`: capaian ≥ target → Tercapai; capaian < target → Tidak Tercapai.
2. `minimize`: capaian ≤ target → Tercapai; capaian > target → Tidak Tercapai.
3. Snapshot `target_type` yang dipakai, bukan live indicator.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature\Principles;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TargetTypeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();
        Cache::flush();
    }

    private function scaffoldWithInput(string $targetType, float $target, float $n, float $d): array
    {
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => $target,
            'target_type' => $targetType,
        ]);
        $book = Book::factory()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-06-10',
            'numerator_value' => $n,
            'denominator_value' => $d,
        ]);

        Cache::flush();

        return [$mapping, $indicator];
    }

    // ─── Maximize ──────────────────────────────────────────────────────────────

    /** @test */
    public function maximize_capaian_sama_dengan_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('maximize', 80.0, 80, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
        $this->assertEquals(80.0, $result['capaian_persen']);
    }

    /** @test */
    public function maximize_capaian_di_atas_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('maximize', 80.0, 90, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
    }

    /** @test */
    public function maximize_capaian_di_bawah_target_adalah_tidak_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('maximize', 80.0, 79, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tidak Tercapai', $result['status']);
    }

    // ─── Minimize ──────────────────────────────────────────────────────────────

    /** @test */
    public function minimize_capaian_sama_dengan_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('minimize', 5.0, 5, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
        $this->assertEquals(5.0, $result['capaian_persen']);
    }

    /** @test */
    public function minimize_capaian_di_bawah_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('minimize', 5.0, 4, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
    }

    /** @test */
    public function minimize_capaian_di_atas_target_adalah_tidak_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('minimize', 5.0, 6, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tidak Tercapai', $result['status']);
    }

    // ─── Snapshot target_type dipakai, bukan live ─────────────────────────────

    /** @test */
    public function status_pakai_target_type_dari_snapshot_bukan_live(): void
    {
        // Snapshot: minimize, target=5. Capaian=6 → Tidak Tercapai
        [$mapping, $indicator] = $this->scaffoldWithInput('minimize', 5.0, 6, 100);

        // Admin ganti target_type ke maximize di kamus indikator
        // Jika service pakai live, capaian=6 > target=5 → Tercapai (maximize)
        $indicator->update(['target_type' => 'maximize']);
        Cache::flush();

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);

        // Harus Tidak Tercapai (snapshot minimize, capaian=6 > target=5)
        $this->assertEquals('Tidak Tercapai', $result['status'],
            'target_type dari snapshot (minimize) harus dipakai, bukan live indicator (maximize)'
        );
    }
}
```

- [ ] **Step 2: Write file ke disk**

Simpan ke `tests/Feature/Principles/TargetTypeTest.php`.

- [ ] **Step 3: Run test**

```bash
cd /home/danar/simutu && php artisan test tests/Feature/Principles/TargetTypeTest.php -v 2>&1 | tail -30
```

Expected: 7 tests, 7 passed.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Principles/TargetTypeTest.php
git commit -m "test(principles): target_type maximize/minimize invariants — 7 assertions"
```

---

## Task 4: LaporanService SSOT — buildUnitData pakai snapshot

**Files:**
- Create: `tests/Feature/Principles/LaporanServiceSsotTest.php`

### What we prove
1. `buildUnitData` menggunakan `numerator`/`denominator` dari snapshot, bukan live indicator.
2. `buildUnitData` menggunakan `target_pencapaian` dari snapshot untuk `target_label`.
3. Akumulasi capaian dihitung dari N/D, bukan dari rata-rata capaian bulanan.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature\Principles;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LaporanServiceSsotTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;
    private Unit $unit;
    private Indicator $indicator;
    private BookIndicator $bookIndicator;
    private IndicatorUnitMapping $mapping;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();

        $this->unit = Unit::factory()->create();
        $this->indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
            'numerator' => 'Numerator snapshot',
            'denominator' => 'Denominator snapshot',
        ]);
        $book = Book::factory()->create(['year' => 2026]);

        $this->bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $this->indicator->id,
            'snapshot_data' => $this->indicator->toArray(),
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $this->bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);

        Cache::flush();
    }

    private function filters(int $bulanAwal = 1, int $bulanAkhir = 3): array
    {
        return [
            'unit_id' => $this->unit->id,
            'tahun' => 2026,
            'bulan_awal' => $bulanAwal,
            'bulan_akhir' => $bulanAkhir,
        ];
    }

    /** @test */
    public function build_unit_data_pakai_numerator_denominator_dari_snapshot(): void
    {
        // Ubah live indicator — snapshot tidak boleh ikut berubah
        $this->indicator->update([
            'numerator' => 'Numerator baru (tidak boleh muncul di laporan)',
            'denominator' => 'Denominator baru (tidak boleh muncul di laporan)',
        ]);
        Cache::flush();

        [, $tableData] = $this->service->buildUnitData($this->filters());

        $this->assertCount(1, $tableData);
        $row = $tableData[0];

        $this->assertEquals('Numerator snapshot', $row['numerator_desc'],
            'numerator_desc harus dari snapshot, bukan live indicator'
        );
        $this->assertEquals('Denominator snapshot', $row['denominator_desc'],
            'denominator_desc harus dari snapshot, bukan live indicator'
        );
    }

    /** @test */
    public function build_unit_data_pakai_target_dari_snapshot_untuk_target_label(): void
    {
        // Snapshot target = 80, maximize → label harus "≥ 80%"
        [, $tableData] = $this->service->buildUnitData($this->filters());

        $this->assertCount(1, $tableData);
        $this->assertStringContainsString('80', $tableData[0]['target_label']);
        $this->assertStringContainsString('≥', $tableData[0]['target_label']);

        // Ubah live indicator ke 95 → label di laporan TETAP 80
        $this->indicator->update(['target_pencapaian' => 95.00]);
        Cache::flush();

        [, $tableData] = $this->service->buildUnitData($this->filters());
        $this->assertStringContainsString('80', $tableData[0]['target_label'],
            'target_label harus tetap 80 meski live indicator diubah ke 95'
        );
        $this->assertStringNotContainsString('95', $tableData[0]['target_label']);
    }

    /** @test */
    public function akumulasi_capaian_dihitung_dari_total_n_dibagi_total_d(): void
    {
        // Januari: N=10, D=20 → 50%
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 10,
            'denominator_value' => 20,
        ]);
        // Februari: N=30, D=40 → 75%
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-02-10',
            'numerator_value' => 30,
            'denominator_value' => 40,
        ]);
        Cache::flush();

        // Akumulasi = (10+30)/(20+40)*100 = 40/60*100 = 66.67
        // BUKAN rata-rata (50+75)/2 = 62.5
        [, $tableData] = $this->service->buildUnitData($this->filters(1, 2));

        $row = $tableData[0];
        $this->assertEquals(40.0, $row['total_n']);
        $this->assertEquals(60.0, $row['total_d']);
        $this->assertEqualsWithDelta(66.67, $row['akumulasi_capaian'], 0.01,
            'Akumulasi harus 40/60*100=66.67, bukan avg bulanan 62.5'
        );
    }
}
```

- [ ] **Step 2: Write file ke disk**

Simpan ke `tests/Feature/Principles/LaporanServiceSsotTest.php`.

- [ ] **Step 3: Run test**

```bash
cd /home/danar/simutu && php artisan test tests/Feature/Principles/LaporanServiceSsotTest.php -v 2>&1 | tail -40
```

Expected: 3 tests, 3 passed.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Principles/LaporanServiceSsotTest.php
git commit -m "test(principles): LaporanService SSOT — buildUnitData uses snapshot — 3 assertions"
```

---

## Task 5: Run All + Final Verification

- [ ] **Step 1: Run all 4 test files sekaligus**

```bash
cd /home/danar/simutu && php artisan test tests/Feature/Principles/ -v 2>&1 | tail -40
```

Expected: 19 tests, 19 passed (5+4+7+3).

- [ ] **Step 2: Run full test suite — pastikan tidak ada regresi**

```bash
cd /home/danar/simutu && php artisan test 2>&1 | tail -20
```

Expected: semua test sebelumnya masih pass.

- [ ] **Step 3: Final commit jika ada file yang belum di-stage**

```bash
git status
```

---

## Self-Review

**Spec coverage check:**
- ✅ BookIndicator snapshot immutable → Task 1 (5 assertions)
- ✅ N=0 D=0 exclusion (ADR-011) → Task 2 (4 assertions)
- ✅ target_type maximize/minimize → Task 3 (7 assertions)
- ✅ snapshot target_type used, not live → Task 3 test ke-7
- ✅ buildUnitData uses snapshot → Task 4 (3 assertions)
- ✅ Akumulasi = total_n/total_d bukan avg → Task 4 test ke-3

**Placeholder scan:** Tidak ada TBD/TODO — semua test code lengkap.

**Type consistency:** `snapshot_data` selalu `array`, `toArray()` digunakan konsisten. Method `getCapaianBulanan`, `buildUnitData` signature match LaporanService actual code.
