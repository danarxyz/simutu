<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\LaporanTabs;
use App\Filament\Admin\Pages\LaporanRS\LaporanImpRs;
use App\Filament\Admin\Pages\LaporanRS\LaporanImpUnit;
use App\Filament\Admin\Pages\LaporanRS\LaporanInm;
use App\Filament\Admin\Pages\LaporanUnit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanMenuTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        return $user;
    }

    public function test_sidebar_hanya_punya_satu_menu_laporan(): void
    {
        $this->admin();

        $terdaftar = collect(LaporanTabs::all())
            ->filter(fn (array $tab): bool => $tab[0]::shouldRegisterNavigation())
            ->map(fn (array $tab): string => $tab[0])
            ->all();

        $this->assertSame([LaporanInm::class], $terdaftar);
        $this->assertSame('Laporan mutu', LaporanInm::getNavigationLabel());
    }

    public function test_menu_laporan_menyala_di_keempat_halaman(): void
    {
        $this->admin();

        $pola = LaporanInm::getNavigationItemActiveRoutePattern();

        $this->assertCount(4, $pola);
        foreach ([LaporanInm::class, LaporanImpRs::class, LaporanImpUnit::class, LaporanUnit::class] as $kelas) {
            $this->assertContains($kelas::getRouteName(), $pola);
        }
    }

    public function test_alamat_lama_tetap_dan_tab_ada_di_tiap_halaman(): void
    {
        $this->admin();

        $this->assertStringEndsWith('/laporan-rs/inm', LaporanInm::getUrl());
        $this->assertStringEndsWith('/laporan-rs/imp-rs', LaporanImpRs::getUrl());
        $this->assertStringEndsWith('/laporan-rs/imp-unit', LaporanImpUnit::getUrl());
        $this->assertStringEndsWith('/laporan-unit', LaporanUnit::getUrl());

        foreach ([LaporanInm::class, LaporanImpRs::class, LaporanImpUnit::class, LaporanUnit::class] as $kelas) {
            Livewire::test($kelas)
                ->assertOk()
                ->assertSeeHtml('aria-label="Jenis laporan"')
                ->assertSeeInOrder(['INM', 'IMP RS', 'IMP Unit', 'Per unit']);
        }
    }
}
