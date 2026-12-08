<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetSuperadminCommandTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_grants_superadmin_to_an_admin(): void
    {
        $admin = User::factory()->create(['username' => 'kepala_it']);
        $admin->assignRole('admin');

        $this->artisan('user:superadmin', ['username' => 'kepala_it'])->assertSuccessful();

        $this->assertTrue($admin->fresh()->isSuperadmin());
    }

    public function test_revokes_superadmin(): void
    {
        $admin = User::factory()->create(['username' => 'kepala_it']);
        $admin->assignRole('admin');
        $admin->forceFill(['is_superadmin' => true])->save();

        $this->artisan('user:superadmin', ['username' => 'kepala_it', '--revoke' => true])->assertSuccessful();

        $this->assertFalse($admin->fresh()->is_superadmin);
    }

    public function test_refuses_non_admin(): void
    {
        $operator = User::factory()->create(['username' => 'operator1']);
        $operator->assignRole('pengisi_data_unit');

        $this->artisan('user:superadmin', ['username' => 'operator1'])->assertFailed();

        $this->assertFalse($operator->fresh()->is_superadmin);
    }

    public function test_fails_for_unknown_username(): void
    {
        $this->artisan('user:superadmin', ['username' => 'tidak_ada'])->assertFailed();
    }
}
