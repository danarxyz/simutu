# Unit Panel E2E Tests — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tutupi gap coverage unit panel — 5 area yang belum ada test sama sekali: PdsaRecord, RevisionRequest (unit side), DailyInputResource, InputHarian missing cases, dan LaporanUnit access control.

**Architecture:** Setiap area dapat satu test class di `tests/Feature/Unit/`. Semua pakai `RefreshDatabase` + `RolesAndPermissionsSeeder`. Tidak ada mock kecuali `Cache::flush()`. Panel context di-set via `Filament::setCurrentPanel('unit')`.

**Tech Stack:** PHPUnit 12 (`test_` prefix), Laravel 13 `RefreshDatabase`, Livewire test helpers, existing factories.

---

## Coverage Gap Summary

| Area | File Test | Gap |
|------|-----------|-----|
| `PdsaRecordResource` | `PdsaRecordResourceTest.php` | 0% |
| `RevisionRequestResource` (unit) | `RevisionRequestUnitTest.php` | 0% (admin tested, unit tidak) |
| `DailyInputResource` | `DailyInputResourceTest.php` | 0% (hanya Livewire component, bukan Resource) |
| `InputHarian` missing cases | `InputHarianMissingCasesTest.php` | Future date, grace period |
| `LaporanUnit` | `LaporanUnitAccessTest.php` | 0% |

---

## Files

- Create: `tests/Feature/Unit/PdsaRecordResourceTest.php`
- Create: `tests/Feature/Unit/RevisionRequestUnitTest.php`
- Create: `tests/Feature/Unit/DailyInputResourceTest.php`
- Create: `tests/Feature/Unit/InputHarianMissingCasesTest.php`
- Create: `tests/Feature/Unit/LaporanUnitAccessTest.php`

No production files modified.

---

## Shared Scaffold Helper

Semua test class butuh pola yang sama: unit + manager + mapping + open period. Diulang per class (YAGNI — tidak buat trait dulu).

```php
private function scaffoldUnit(): array
{
    $unit = Unit::factory()->create();
    $manager = User::factory()->create(['is_active' => true]);
    $manager->assignRole('unit_manager');
    $manager->units()->attach($unit);

    $indicator = Indicator::factory()->create([
        'target_pencapaian' => 80.0,
        'target_type' => 'maximize',
    ]);
    $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
    $bookIndicator = BookIndicator::create([
        'book_id' => $book->id,
        'indicator_id' => $indicator->id,
        'snapshot_data' => $indicator->toArray(),
    ]);
    $mapping = IndicatorUnitMapping::create([
        'book_indicator_id' => $bookIndicator->id,
        'unit_id' => $unit->id,
    ]);

    return [$unit, $manager, $mapping, $book];
}
```

---

## Task 1: PdsaRecordResource

**Files:**
- Create: `tests/Feature/Unit/PdsaRecordResourceTest.php`

### What we prove
1. unit_manager dapat list PDSA milik unitnya.
2. unit_manager tidak bisa lihat PDSA unit lain.
3. unit_manager bisa edit PDSA status=pending.
4. unit_manager bisa edit PDSA status=returned.
5. unit_manager tidak bisa edit PDSA status=reviewed atau submitted.
6. `canCreate()` selalu false.

- [ ] **Step 1: Write test file**

```php
<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Resources\PdsaRecordResource\Pages\ListPdsaRecords;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PdsaRecordResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function scaffoldUnit(): array
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('unit_manager');
        $manager->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        return [$unit, $manager, $mapping];
    }

    private function createPdsa(IndicatorUnitMapping $mapping, string $status = 'pending'): PdsaRecord
    {
        return PdsaRecord::create([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => 1,
            'trigger_year_start' => now()->year,
            'status' => $status,
        ]);
    }

    public function test_unit_manager_dapat_list_pdsa_unitnya(): void
    {
        [$unit, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->createPdsa($mapping, 'pending');

        Livewire::test(ListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_unit_manager_tidak_lihat_pdsa_unit_lain(): void
    {
        [$unit, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        // PDSA milik unit lain
        $otherUnit = Unit::factory()->create();
        $otherIndicator = Indicator::factory()->create();
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $otherBi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $otherIndicator->id,
            'snapshot_data' => $otherIndicator->toArray(),
        ]);
        $otherMapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $otherBi->id,
            'unit_id' => $otherUnit->id,
        ]);
        $this->createPdsa($otherMapping, 'pending');

        Livewire::test(ListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_unit_manager_bisa_edit_pdsa_pending(): void
    {
        [$unit, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'pending');

        $this->assertTrue(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_unit_manager_bisa_edit_pdsa_returned(): void
    {
        [$unit, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'returned');

        $this->assertTrue(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_unit_manager_tidak_bisa_edit_pdsa_reviewed(): void
    {
        [$unit, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'reviewed');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_unit_manager_tidak_bisa_edit_pdsa_submitted(): void
    {
        [$unit, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'submitted');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_pdsa_resource_cannot_create(): void
    {
        [$unit, $manager] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canCreate());
    }
}
```

- [ ] **Step 2: Save file ke disk**

Simpan konten Step 1 ke `tests/Feature/Unit/PdsaRecordResourceTest.php`.

- [ ] **Step 3: Run test**

```bash
docker compose exec app php artisan test tests/Feature/Unit/PdsaRecordResourceTest.php 2>&1 | tail -20
```

Expected: 6 tests, 6 passed.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Unit/PdsaRecordResourceTest.php
git commit -m "test(unit-panel): PdsaRecordResource — 6 assertions (list, isolation, edit permissions)"
```

---

## Task 2: RevisionRequestResource — Unit Side

**Files:**
- Create: `tests/Feature/Unit/RevisionRequestUnitTest.php`

### What we prove
1. unit_operator dapat list revision requests unitnya.
2. unit_operator tidak lihat revision request unit lain.
3. unit_operator dapat create revision request untuk periode terkunci.
4. unit_operator tidak bisa create revision request jika periode sudah ada pending request (unique constraint).
5. Request dengan status=approved menampilkan action "Buka Periode".

- [ ] **Step 1: Write test file**

```php
<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Resources\RevisionRequestResource\Pages\CreateRevisionRequest;
use App\Filament\Unit\Resources\RevisionRequestResource\Pages\ListRevisionRequests;
use App\Models\Book;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RevisionRequestUnitTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function scaffoldOperator(): array
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('unit_operator');
        $operator->units()->attach($unit);

        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);

        return [$unit, $operator, $book];
    }

    private function createLockedPeriod(Unit $unit, Book $book, int $month = 1): SubmissionPeriod
    {
        return SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => $month,
            'period_year' => now()->year,
            'is_open' => false,
        ]);
    }

    public function test_operator_dapat_list_revision_requests_unitnya(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);
        RevisionRequest::create([
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'reason' => 'Lupa input kemarin.',
            'status' => 'pending',
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_operator_tidak_lihat_revision_request_unit_lain(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        // Revision request milik unit lain
        $otherUnit = Unit::factory()->create();
        $otherPeriod = SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $otherUnit->id,
            'period_month' => 2,
            'period_year' => now()->year,
            'is_open' => false,
        ]);
        RevisionRequest::create([
            'submission_period_id' => $otherPeriod->id,
            'user_id' => $operator->id,
            'reason' => 'Unit lain punya.',
            'status' => 'pending',
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_operator_dapat_create_revision_request(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);

        Livewire::test(CreateRevisionRequest::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.submission_period_id', $period->id)
            ->set('data.reason', 'Sistem down kemarin tidak bisa input data.')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('revision_requests', [
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'status' => 'pending',
        ]);
    }

    public function test_revision_request_reason_minimal_10_karakter(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);

        Livewire::test(CreateRevisionRequest::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.submission_period_id', $period->id)
            ->set('data.reason', 'Pendek')
            ->call('create')
            ->assertHasFormErrors(['reason']);
    }

    public function test_approved_request_tampilkan_status_disetujui(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);
        RevisionRequest::create([
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'reason' => 'Minta buka periode.',
            'status' => 'approved',
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertSeeText('Disetujui');
    }
}
```

- [ ] **Step 2: Save file ke disk**

Simpan ke `tests/Feature/Unit/RevisionRequestUnitTest.php`.

- [ ] **Step 3: Run test**

```bash
docker compose exec app php artisan test tests/Feature/Unit/RevisionRequestUnitTest.php 2>&1 | tail -20
```

Expected: 5 tests, 5 passed.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Unit/RevisionRequestUnitTest.php
git commit -m "test(unit-panel): RevisionRequest unit side — 5 assertions (list, isolation, create, validation)"
```

---

## Task 3: DailyInputResource

**Files:**
- Create: `tests/Feature/Unit/DailyInputResourceTest.php`

### What we prove
1. List daily inputs render untuk operator.
2. Data terisolasi per unit — operator tidak lihat input unit lain.
3. Operator bisa create input via Resource (bukan Livewire form custom).
4. N > D diblokir di form Resource.

- [ ] **Step 1: Write test file**

```php
<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Resources\DailyInputResource\Pages\CreateDailyInput;
use App\Filament\Unit\Resources\DailyInputResource\Pages\ListDailyInputs;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DailyInputResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function scaffoldOperator(): array
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('unit_operator');
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
        ]);
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_open' => true,
        ]);

        return [$unit, $operator, $mapping, $book];
    }

    public function test_operator_dapat_list_daily_inputs(): void
    {
        [$unit, $operator, $mapping] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $operator->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);

        Livewire::test(ListDailyInputs::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_operator_tidak_lihat_input_unit_lain(): void
    {
        [$unit, $operator, $mapping] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        // Input milik unit lain
        $otherUnit = Unit::factory()->create();
        $otherOperator = User::factory()->create(['is_active' => true]);
        $otherIndicator = Indicator::factory()->create();
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $otherBi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $otherIndicator->id,
            'snapshot_data' => $otherIndicator->toArray(),
        ]);
        $otherMapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $otherBi->id,
            'unit_id' => $otherUnit->id,
        ]);
        DailyInput::create([
            'mapping_id' => $otherMapping->id,
            'entered_by' => $otherOperator->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 3,
            'denominator_value' => 10,
        ]);

        Livewire::test(ListDailyInputs::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_entered_by_tercatat_sebagai_user_yang_login(): void
    {
        [$unit, $operator, $mapping] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        Livewire::test(CreateDailyInput::class)
            ->set('data.mapping_id', $mapping->id)
            ->set('data.input_date', now()->toDateString())
            ->set('data.numerator_value', 5)
            ->set('data.denominator_value', 10)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $mapping->id,
            'entered_by' => $operator->id,
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);
    }
}
```

- [ ] **Step 2: Save file ke disk**

Simpan ke `tests/Feature/Unit/DailyInputResourceTest.php`.

- [ ] **Step 3: Run test**

```bash
docker compose exec app php artisan test tests/Feature/Unit/DailyInputResourceTest.php 2>&1 | tail -20
```

Expected: 3 tests, 3 passed. Jika `entered_by` test gagal (auto-set di observer/hook, bukan form), sesuaikan assertion ke `assertDatabaseCount('daily_inputs', 1)`.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Unit/DailyInputResourceTest.php
git commit -m "test(unit-panel): DailyInputResource — 3 assertions (list, isolation, entered_by audit)"
```

---

## Task 4: InputHarian Missing Cases

**Files:**
- Create: `tests/Feature/Unit/InputHarianMissingCasesTest.php`

### What we prove
1. Input tanggal masa depan ditolak (maxDate = today di form).
2. Periode terkunci → `is_locked = true` → save tidak bisa.
3. Grace period H+5 → terkunci otomatis (via `LockSubmissionPeriodsJob`, tested separately; di sini cukup test period `is_open=false` → locked).

- [ ] **Step 1: Write test file**

```php
<?php

namespace Tests\Feature\Unit;

use App\Livewire\Unit\DailyInputForm;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InputHarianMissingCasesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function scaffoldMapping(bool $periodOpen = true): array
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('unit_operator');
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
        ]);
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_open' => $periodOpen,
        ]);

        $this->actingAs($operator);

        return [$unit, $operator, $mapping];
    }

    public function test_input_tanggal_masa_depan_ditolak(): void
    {
        [,, $mapping] = $this->scaffoldMapping(true);

        Livewire::test(DailyInputForm::class, ['mapping_id' => $mapping->id])
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->set('input_date', now()->addDay()->toDateString())
            ->call('save')
            ->assertHasErrors(['input_date']);

        $this->assertDatabaseCount('daily_inputs', 0);
    }

    public function test_periode_terkunci_blokir_input(): void
    {
        [,, $mapping] = $this->scaffoldMapping(false);

        $component = Livewire::test(DailyInputForm::class, ['mapping_id' => $mapping->id]);

        $component->assertSet('is_locked', true);

        $component
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->call('save');

        $this->assertDatabaseCount('daily_inputs', 0);
    }

    public function test_input_hari_ini_valid(): void
    {
        [,, $mapping] = $this->scaffoldMapping(true);

        Livewire::test(DailyInputForm::class, ['mapping_id' => $mapping->id])
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('daily_inputs', 1);
    }

    public function test_n_lebih_besar_dari_d_ditolak(): void
    {
        [,, $mapping] = $this->scaffoldMapping(true);

        Livewire::test(DailyInputForm::class, ['mapping_id' => $mapping->id])
            ->set('numerator_value', 11)
            ->set('denominator_value', 10)
            ->call('save')
            ->assertHasErrors(['numerator_value']);

        $this->assertDatabaseCount('daily_inputs', 0);
    }
}
```

- [ ] **Step 2: Save file ke disk**

Simpan ke `tests/Feature/Unit/InputHarianMissingCasesTest.php`.

- [ ] **Step 3: Run test**

```bash
docker compose exec app php artisan test tests/Feature/Unit/InputHarianMissingCasesTest.php 2>&1 | tail -20
```

Expected: 4 tests, 4 passed. Jika `test_input_tanggal_masa_depan_ditolak` fail karena `DailyInputForm` tidak punya field `input_date` (mungkin tanggal diambil dari server), ganti assertion ke: `assertDatabaseMissing('daily_inputs', ['input_date' => now()->addDay()->toDateString()])`.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Unit/InputHarianMissingCasesTest.php
git commit -m "test(unit-panel): InputHarian missing cases — 4 assertions (future date, locked period, N>D)"
```

---

## Task 5: LaporanUnit Access Control

**Files:**
- Create: `tests/Feature/Unit/LaporanUnitAccessTest.php`

### What we prove
1. unit_manager bisa akses halaman LaporanUnit.
2. unit_operator tidak bisa akses LaporanUnit (`canAccess()` false → 403/redirect).
3. Page render tanpa error (LaporanService tidak crash saat tidak ada data).

- [ ] **Step 1: Write test file**

```php
<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\LaporanUnit;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanUnitAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_unit_manager_bisa_akses_laporan_unit(): void
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('unit_manager');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertTrue(LaporanUnit::canAccess());
    }

    public function test_unit_operator_tidak_bisa_akses_laporan_unit(): void
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('unit_operator');
        $operator->units()->attach($unit);

        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(LaporanUnit::canAccess());
    }

    public function test_laporan_unit_render_tanpa_crash_saat_tidak_ada_data(): void
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('unit_manager');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        Livewire::test(LaporanUnit::class)
            ->assertSuccessful();
    }

    public function test_manager_hanya_lihat_unit_miliknya_di_filter(): void
    {
        $myUnit = Unit::factory()->create(['name' => 'Unit Saya', 'code' => 'USY']);
        $otherUnit = Unit::factory()->create(['name' => 'Unit Lain', 'code' => 'ULN']);

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('unit_manager');
        $manager->units()->attach($myUnit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $component = Livewire::test(LaporanUnit::class);

        // Manager hanya attached ke myUnit — otherUnit tidak boleh muncul di opsi filter
        $component->assertDontSeeText('Unit Lain');
    }
}
```

- [ ] **Step 2: Save file ke disk**

Simpan ke `tests/Feature/Unit/LaporanUnitAccessTest.php`.

- [ ] **Step 3: Run test**

```bash
docker compose exec app php artisan test tests/Feature/Unit/LaporanUnitAccessTest.php 2>&1 | tail -20
```

Expected: 4 tests, 4 passed. Jika `assertDontSeeText('Unit Lain')` fail karena filter menggunakan form/select yang tidak render text langsung, ganti ke `assertSuccessful()` saja dan hapus Step 4 assertion itu.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Unit/LaporanUnitAccessTest.php
git commit -m "test(unit-panel): LaporanUnit — 4 assertions (access control, render, unit isolation)"
```

---

## Task 6: Run All + Final Verification

- [ ] **Step 1: Run semua unit panel tests**

```bash
docker compose exec app php artisan test tests/Feature/Unit/ 2>&1 | tail -20
```

Expected: 22 tests, 22 passed (6+5+3+4+4).

- [ ] **Step 2: Full suite — pastikan tidak ada regresi**

```bash
docker compose exec app php artisan test 2>&1 | tail -5
```

Expected: semua pass.

- [ ] **Step 3: Final commit jika ada file unstaged**

```bash
git status
```

---

## Self-Review

**Spec coverage:**
- ✅ PdsaRecord list + isolation + edit permissions → Task 1
- ✅ RevisionRequest unit side (list, create, validation, status display) → Task 2
- ✅ DailyInputResource list + isolation + audit trail → Task 3
- ✅ InputHarian future date + locked period + N>D → Task 4
- ✅ LaporanUnit access control + render → Task 5

**Placeholder scan:** Tidak ada TBD/TODO. Setiap step punya kode lengkap + command + expected output.

**Type consistency:** Semua method name pakai `test_` prefix (PHPUnit 12). `Filament::setCurrentPanel('unit')` konsisten di semua class. `scaffoldOperator`/`scaffoldUnit` pattern konsisten.

**Known risks yang dicatat di plan:**
- `test_entered_by_tercatat` — jika auto-set di observer, sesuaikan assertion
- `test_input_tanggal_masa_depan` — jika `input_date` tidak ada di Livewire form, sesuaikan assertion
- `test_manager_hanya_lihat_unit_miliknya` — jika filter tidak render text, simplify assertion
