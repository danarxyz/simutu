<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\MonitoringPengisian;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringPengisianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(MonitoringPengisian::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(MonitoringPengisian::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(MonitoringPengisian::class)->assertSuccessful();
    }
}
