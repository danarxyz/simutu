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
        $manager->assignRole('penanggungjawab_unit');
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
        [$quarter, $year] = $this->defaultFilterPeriod();

        return PdsaRecord::create([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => $quarter,
            'trigger_year_start' => $year,
            'status' => $status,
        ]);
    }

    /**
     * Mirrors PdsaRecordResource's default table filter (previous quarter),
     * so fixture records always match the default-filtered list regardless
     * of the date the test suite is run.
     *
     * @return array{0: int, 1: int}
     */
    private function defaultFilterPeriod(): array
    {
        $currentQuarter = (int) ceil(now()->month / 3);

        return $currentQuarter === 1
            ? [4, now()->year - 1]
            : [$currentQuarter - 1, now()->year];
    }

    public function test_unit_manager_dapat_list_pdsa_unitnya(): void
    {
        [, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->createPdsa($mapping, 'pending');

        Livewire::test(ListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_unit_manager_tidak_lihat_pdsa_unit_lain(): void
    {
        [, $manager] = $this->scaffoldUnit();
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
        [, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'pending');

        $this->assertTrue(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_unit_manager_bisa_edit_pdsa_returned(): void
    {
        [, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'returned');

        $this->assertTrue(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_unit_manager_tidak_bisa_edit_pdsa_reviewed(): void
    {
        [, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'reviewed');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_unit_manager_tidak_bisa_edit_pdsa_submitted(): void
    {
        [, $manager, $mapping] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsa($mapping, 'submitted');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record));
    }

    public function test_pdsa_resource_cannot_create(): void
    {
        [, $manager] = $this->scaffoldUnit();
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canCreate());
    }
}
