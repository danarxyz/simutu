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
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertTrue(LaporanUnit::canAccess());
    }

    public function test_unit_operator_tidak_bisa_akses_laporan_unit(): void
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(LaporanUnit::canAccess());
    }

    public function test_laporan_unit_render_tanpa_crash_saat_tidak_ada_data(): void
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        Livewire::test(LaporanUnit::class)
            ->assertSuccessful();
    }

    public function test_manager_hanya_lihat_unit_miliknya_di_filter(): void
    {
        $myUnit = Unit::factory()->create(['name' => 'Unit Saya', 'code' => 'USY']);
        Unit::factory()->create(['name' => 'Unit Lain', 'code' => 'ULN']);

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($myUnit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $component = Livewire::test(LaporanUnit::class);

        $component->assertDontSeeText('Unit Lain');
    }
}
