<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\UnitResource\Pages\CreateUnit;
use App\Filament\Admin\Resources\UnitResource\Pages\EditUnit;
use App\Filament\Admin\Resources\UnitResource\Pages\ListUnits;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnitResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_unit(): void
    {
        Livewire::test(CreateUnit::class)
            ->set('data.name', 'ICU')
            ->set('data.code', 'ICU-001')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('units', ['name' => 'ICU', 'code' => 'ICU-001']);
    }

    public function test_admin_can_edit_unit(): void
    {
        $unit = Unit::factory()->create(['name' => 'Lama', 'code' => 'U-001']);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->set('data.name', 'Baru')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'name' => 'Baru']);
    }

    public function test_admin_can_assign_atasan_langsung(): void
    {
        $unit = Unit::factory()->create(['name' => 'ICU', 'code' => 'ICU-2']);
        $atasan = User::factory()->create(['name' => 'dr. Kabid Yanmed']);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->set('data.atasan_user_id', $atasan->id)
            ->set('data.jabatan_atasan', 'Kabid Pelayanan Medik')
            ->call('save')
            ->assertHasNoFormErrors();

        // Dipakai untuk kotak "Disetujui oleh" di laporan bulanan unit ini.
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'atasan_user_id' => $atasan->id,
            'jabatan_atasan' => 'Kabid Pelayanan Medik',
        ]);
    }

    public function test_admin_can_soft_delete_unit(): void
    {
        $unit = Unit::factory()->create();

        Livewire::test(ListUnits::class)
            ->callTableAction('delete', $unit);

        $this->assertSoftDeleted('units', ['id' => $unit->id]);
    }

    public function test_admin_can_restore_soft_deleted_unit(): void
    {
        $unit = Unit::factory()->create();
        $unit->delete();

        Livewire::test(ListUnits::class)
            ->callTableAction('restore', $unit);

        $this->assertNotSoftDeleted('units', ['id' => $unit->id]);
    }

    public function test_cannot_delete_unit_with_active_mappings(): void
    {
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create();
        $bi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bi->id,
            'unit_id' => $unit->id,
        ]);

        Livewire::test(ListUnits::class)
            ->callTableAction('delete', $unit)
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'deleted_at' => null]);
    }

    public function test_unit_requires_name_and_code(): void
    {
        Livewire::test(CreateUnit::class)
            ->set('data.name', '')
            ->set('data.code', '')
            ->call('create')
            ->assertHasFormErrors(['name', 'code']);
    }

    public function test_unit_code_must_be_unique(): void
    {
        Unit::factory()->create(['code' => 'DUPLIKAT']);

        Livewire::test(CreateUnit::class)
            ->set('data.name', 'Unit Baru')
            ->set('data.code', 'DUPLIKAT')
            ->call('create')
            ->assertHasFormErrors(['code']);
    }
}
