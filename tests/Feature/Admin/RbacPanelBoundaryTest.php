<?php

namespace Tests\Feature\Admin;

use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacPanelBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        if (in_array($role, ['unit_operator', 'unit_manager'])) {
            $user->units()->attach(Unit::factory()->create());
        }
        return $user;
    }

    public function test_admin_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($this->makeUser('admin')->canAccessPanel($panel));
    }

    public function test_manajemen_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($this->makeUser('manajemen')->canAccessPanel($panel));
    }

    public function test_unit_operator_tidak_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->makeUser('unit_operator')->canAccessPanel($panel));
    }

    public function test_unit_manager_tidak_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->makeUser('unit_manager')->canAccessPanel($panel));
    }

    public function test_admin_tidak_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertFalse($this->makeUser('admin')->canAccessPanel($panel));
    }

    public function test_manajemen_tidak_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertFalse($this->makeUser('manajemen')->canAccessPanel($panel));
    }

    public function test_unit_operator_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertTrue($this->makeUser('unit_operator')->canAccessPanel($panel));
    }

    public function test_unit_manager_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertTrue($this->makeUser('unit_manager')->canAccessPanel($panel));
    }

    public function test_user_inactive_tidak_dapat_akses_panel_manapun(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $user->assignRole('admin');

        $adminPanel = Filament::getPanel('admin');
        $unitPanel  = Filament::getPanel('unit');

        $this->assertFalse($user->canAccessPanel($adminPanel));
        $this->assertFalse($user->canAccessPanel($unitPanel));
    }
}
