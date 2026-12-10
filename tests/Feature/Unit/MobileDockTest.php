<?php

namespace Tests\Feature\Unit;

use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileDockTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $user->units()->attach(Unit::factory()->create());

        return $user;
    }

    private function renderDock(User $user): string
    {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        return view('filament.unit.components.mobile-dock')->render();
    }

    public function test_dock_hanya_untuk_layar_kecil_dan_punya_label(): void
    {
        $html = $this->renderDock($this->userWithRole('penanggungjawab_unit'));

        $this->assertStringContainsString('aria-label="Navigasi utama ponsel"', $html);
        $this->assertStringContainsString('md:hidden', $html);
        $this->assertStringContainsString('aria-label="Input harian"', $html);
        $this->assertStringContainsString('Laporan', $html);
    }

    public function test_dock_tidak_menampilkan_halaman_yang_tidak_boleh_dibuka(): void
    {
        $html = $this->renderDock($this->userWithRole('pengisi_data_unit'));

        $this->assertStringContainsString('Beranda', $html);
        $this->assertStringNotContainsString('>Laporan', $html);
        $this->assertStringNotContainsString('laporan-unit', $html);
    }

    public function test_dock_disembunyikan_saat_menu_samping_terbuka(): void
    {
        $html = $this->renderDock($this->userWithRole('pengisi_data_unit'));

        $this->assertStringContainsString('x-show="! $store.sidebar.isOpen"', $html);
    }

    public function test_dock_tidak_dirender_di_panel_admin(): void
    {
        $this->actingAs($this->userWithRole('penanggungjawab_unit'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertStringNotContainsString('Navigasi utama ponsel', view('filament.unit.components.mobile-dock')->render());
    }

    public function test_dock_tidak_tampil_tanpa_login(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->assertStringNotContainsString('Navigasi utama ponsel', view('filament.unit.components.mobile-dock')->render());
    }
}
