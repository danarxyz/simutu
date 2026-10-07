<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\PdsaRecordResource;
use App\Filament\Admin\Resources\PdsaRecordResource\Pages\ListPdsaRecords as AdminListPdsaRecords;
use App\Filament\Admin\Resources\PdsaRecordResource\Pages\ViewPdsaRecord as AdminViewPdsaRecord;
use App\Filament\Unit\Resources\PdsaRecordResource\Pages\EditPdsaRecord as UnitEditPdsaRecord;
use App\Filament\Unit\Resources\PdsaRecordResource\Pages\ListPdsaRecords as UnitListPdsaRecords;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PdsaRecordResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        // Filter Triwulan dan Tahun pada daftar PDSA punya nilai bawaan yang
        // dihitung dari tanggal berjalan (triwulan lalu), sementara data uji di
        // bawah ditanam pada TW 2 2026 secara tetap. Tanpa waktu yang dibekukan,
        // daftar tampak kosong begitu kalender melewati triwulan itu dan tes
        // gagal tanpa ada kode yang berubah.
        $this->travelTo(Carbon::parse('2026-08-15 09:00:00'));
    }

    private function createMappingForUnit(Unit $unit): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create();

        $bi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id' => $unit->id,
        ]);
    }

    private function createPdsaRecord(IndicatorUnitMapping $mapping, string $status = 'pending'): PdsaRecord
    {
        return PdsaRecord::create([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => 2,
            'trigger_year_start' => 2026,
            'plan' => 'Rencana awal.',
            'do_description' => 'Pelaksanaan awal.',
            'study' => 'Evaluasi awal.',
            'action_taken' => 'Tindakan awal.',
            'status' => $status,
        ]);
    }

    // ─── Admin Panel ──────────────────────────────────────────────────────────

    public function test_admin_can_list_all_pdsa_records(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $this->createPdsaRecord($mapping);

        Livewire::test(AdminListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_admin_can_view_pdsa_record(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createPdsaRecord($mapping, 'submitted');

        Livewire::test(AdminViewPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertSeeText('Rencana awal.');
    }

    public function test_admin_cannot_create_pdsa(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $this->assertFalse(PdsaRecordResource::canCreate());
    }

    public function test_admin_reviewing_submitted_pdsa_sends_notification_with_correct_period(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);

        $unitManager = User::factory()->create(['is_active' => true]);
        $unitManager->assignRole('penanggungjawab_unit');
        $unitManager->units()->attach($unit);

        $record = $this->createPdsaRecord($mapping, 'submitted');
        $record->update(['submitted_by' => $unitManager->id]);

        Livewire::test(AdminViewPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'reviewed')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pdsa_records', ['id' => $record->id, 'status' => 'reviewed']);

        $notification = $unitManager->fresh()->notifications()->latest()->first();
        $this->assertNotNull($notification, 'Unit manager should receive a notification when PDSA is reviewed.');
        $this->assertStringContainsString('Triwulan 2', $notification->data['body']);
        $this->assertStringContainsString('2026', $notification->data['body']);
    }

    public function test_admin_returning_pdsa_requires_note(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createPdsaRecord($mapping, 'submitted');

        Livewire::test(AdminViewPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'returned')
            ->callMountedAction()
            ->assertHasErrors(['mountedActions.0.data.admin_note' => 'required']);
    }

    public function test_manajemen_can_view_pdsa_list(): void
    {
        $manajemen = User::factory()->create(['is_active' => true]);
        $manajemen->assignRole('manajemen');
        $this->actingAs($manajemen);
        Filament::setCurrentPanel('admin');

        $unit = Unit::factory()->create();
        $mapping = $this->createMappingForUnit($unit);
        $this->createPdsaRecord($mapping);

        Livewire::test(AdminListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    // ─── Unit Panel ───────────────────────────────────────────────────────────

    public function test_unit_manager_can_list_own_pdsa_records(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $this->createPdsaRecord($mapping);

        Livewire::test(UnitListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_unit_manager_cannot_see_other_unit_pdsa(): void
    {
        $unit = Unit::factory()->create();
        $otherUnit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($otherUnit);
        $this->createPdsaRecord($mapping);

        Livewire::test(UnitListPdsaRecords::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_pengisi_data_unit_cannot_view_pdsa_list(): void
    {
        $unit = Unit::factory()->create();

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(\App\Filament\Unit\Resources\PdsaRecordResource::canViewAny());
    }

    public function test_unit_manager_can_edit_pending_pdsa(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createPdsaRecord($mapping, 'pending');

        Livewire::test(UnitEditPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->set('data.plan', 'Rencana baru.')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pdsa_records', ['id' => $record->id, 'plan' => 'Rencana baru.']);
        $this->assertDatabaseHas('pdsa_records', ['id' => $record->id, 'status' => 'pending']);
    }

    public function test_unit_manager_can_save_partial_pdsa_as_pending_draft(): void
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $record = $this->createPdsaRecord($this->createMappingForUnit($unit), 'pending');
        $record->update(['plan' => null, 'do_description' => null, 'study' => null, 'action_taken' => null]);

        Livewire::test(UnitEditPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->set('data.plan', 'Draft rencana.')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pdsa_records', [
            'id' => $record->id,
            'plan' => 'Draft rencana.',
            'do_description' => null,
            'status' => 'pending',
        ]);
    }

    public function test_unit_manager_cannot_edit_submitted_pdsa(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createPdsaRecord($mapping, 'submitted');

        $this->assertFalse(
            \App\Filament\Unit\Resources\PdsaRecordResource::canEdit($record)
        );
    }

    public function test_unit_manager_submitting_pdsa_notifies_admins_with_correct_period(): void
    {
        $unit = Unit::factory()->create();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $mapping = $this->createMappingForUnit($unit);
        $record = $this->createPdsaRecord($mapping, 'pending');

        Livewire::test(UnitEditPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->set('data.plan', 'Rencana lengkap.')
            ->set('data.do_description', 'Pelaksanaan lengkap.')
            ->set('data.study', 'Evaluasi lengkap.')
            ->set('data.action_taken', 'Tindakan lengkap.')
            ->callAction('submit_pdsa')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pdsa_records', ['id' => $record->id, 'status' => 'submitted']);

        $notification = $admin->fresh()->notifications()->latest()->first();
        $this->assertNotNull($notification, 'Admin should receive a notification when PDSA is submitted.');
        $this->assertStringContainsString('Triwulan 2', $notification->data['body']);
        $this->assertStringContainsString('2026', $notification->data['body']);
    }
}
