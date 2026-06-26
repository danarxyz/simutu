<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\AtlRecordResource\Pages\ListAtlRecords as AdminListAtlRecords;
use App\Filament\Admin\Resources\AtlRecordResource\Pages\ViewAtlRecord as AdminViewAtlRecord;
use App\Filament\Unit\Resources\AtlRecordResource\Pages\ListAtlRecords as UnitListAtlRecords;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AtlRecordResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Seed roles each test because RefreshDatabase only runs migrate:fresh once per
        // process; subsequent test classes only get a transaction, not a re-seed.
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function createMappingForUnit(Unit $unit): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create();

        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id'           => $unit->id,
        ]);
    }

    private function createAtlRecord(IndicatorUnitMapping $mapping, string $status = 'submitted'): AtlRecord
    {
        // Use previous month to match the table's default period filters
        $prevMonth = Carbon::now()->subMonth();

        return AtlRecord::create([
            'mapping_id'   => $mapping->id,
            'period_month' => $prevMonth->month,
            'period_year'  => $prevMonth->year,
            'root_cause'   => 'Kekurangan tenaga.',
            'action_plan'  => 'Rekrutmen segera.',
            'status'       => $status,
        ]);
    }

    // ─── Admin Panel ──────────────────────────────────────────────────────────

    public function test_admin_can_list_all_atl_records(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $this->createAtlRecord($mapping);

        Livewire::test(AdminListAtlRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_admin_can_view_atl_record(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createAtlRecord($mapping);

        Livewire::test(AdminViewAtlRecord::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertSeeText('Kekurangan tenaga.');
    }

    public function test_admin_can_review_submitted_atl(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createAtlRecord($mapping, 'submitted');

        // Review action lives on ViewAtlRecord page, not on the list table
        Livewire::test(AdminViewAtlRecord::class, ['record' => $record->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'reviewed')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('atl_records', [
            'id'     => $record->id,
            'status' => 'reviewed',
        ]);
    }

    public function test_admin_can_return_submitted_atl(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createAtlRecord($mapping, 'submitted');

        // Review action lives on ViewAtlRecord page, not on the list table
        Livewire::test(AdminViewAtlRecord::class, ['record' => $record->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'returned')
            ->set('mountedActions.0.data.admin_note', 'Perlu diperbaiki.')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('atl_records', [
            'id'     => $record->id,
            'status' => 'returned',
        ]);
    }

    public function test_admin_cannot_create_atl(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $this->assertFalse(
            \App\Filament\Admin\Resources\AtlRecordResource::canCreate()
        );
    }

    public function test_manajemen_can_view_atl_list(): void
    {
        $manajemen = User::factory()->create(['is_active' => true]);
        $manajemen->assignRole('manajemen');
        $this->actingAs($manajemen);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $this->createAtlRecord($mapping);

        Livewire::test(AdminListAtlRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    // ─── Unit Panel ───────────────────────────────────────────────────────────

    public function test_unit_manager_can_list_own_atl_records(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $this->createAtlRecord($mapping, 'submitted');

        Livewire::test(UnitListAtlRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_unit_manager_cannot_see_other_unit_atl(): void
    {
        $unit = Unit::factory()->create();
        $otherUnit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($otherUnit);
        $this->createAtlRecord($mapping, 'submitted');

        Livewire::test(UnitListAtlRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_unit_manager_can_edit_pending_atl(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createAtlRecord($mapping, 'pending');

        Livewire::test(UnitListAtlRecords::class)
            ->mountTableAction('edit', $record)
            ->set('mountedActions.0.data.root_cause', 'Penyebab baru.')
            ->set('mountedActions.0.data.action_plan', 'Tindakan baru.')
            ->callMountedTableAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('atl_records', [
            'id'          => $record->id,
            'root_cause'  => 'Penyebab baru.',
            'action_plan' => 'Tindakan baru.',
        ]);
    }

    public function test_unit_manager_can_edit_returned_atl(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createAtlRecord($mapping, 'returned');

        $this->assertTrue(
            \App\Filament\Unit\Resources\AtlRecordResource::canEdit($record)
        );
    }

    public function test_unit_manager_cannot_edit_reviewed_atl(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createAtlRecord($mapping, 'reviewed');

        $this->assertFalse(
            \App\Filament\Unit\Resources\AtlRecordResource::canEdit($record)
        );
    }
}
