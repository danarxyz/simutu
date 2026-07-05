<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditProfilePageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_admin_can_view_profile_page(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)
            ->get('/admin/profile')
            ->assertOk();
    }

    public function test_unit_operator_can_view_profile_page(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)
            ->get('/unit/profile')
            ->assertOk();
    }
}
