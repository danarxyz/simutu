<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class UserResourceResetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_admin_can_reset_user_password(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $target = User::factory()->create([
            'phone_number' => '628123456789',
            'lock_type' => 'hard',
            'locked_at' => now(),
            'failed_login_attempts' => 6,
            'soft_lock_count' => 3,
        ]);

        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $target->getKey()])
            ->callAction('resetPassword')
            ->assertHasNoActionErrors();

        $fresh = $target->fresh();
        $this->assertTrue($fresh->password_change_required);
        $this->assertNull($fresh->lock_type);
        $this->assertEquals(0, $fresh->failed_login_attempts);
        $this->assertNotNull($fresh->temp_password_expires_at);
    }

    public function test_reset_increments_password_reset_count(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $target = User::factory()->create(['password_reset_count' => 1, 'phone_number' => '628123456789']);

        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $target->getKey()])
            ->callAction('resetPassword')
            ->assertHasNoActionErrors();

        $this->assertEquals(2, $target->fresh()->password_reset_count);
    }

    public function test_force_password_change_sets_required_flag(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $target = User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $target->getKey()])
            ->callAction('forcePasswordChange')
            ->assertHasNoActionErrors();

        $this->assertTrue($target->fresh()->password_change_required);
    }

    public function test_manajemen_cannot_reset_password(): void
    {
        $manajemen = User::factory()->create(['is_active' => true]);
        $manajemen->assignRole('manajemen');
        $target = User::factory()->create();

        $this->actingAs($manajemen);

        Livewire::test(ViewUser::class, ['record' => $target->getKey()])
            ->assertActionHidden('resetPassword');
    }

    public function test_admin_cannot_reset_another_admins_password(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $otherAdmin = User::factory()->create(['is_active' => true]);
        $otherAdmin->assignRole('admin');

        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $otherAdmin->getKey()])
            ->assertActionHidden('resetPassword')
            ->assertActionHidden('forcePasswordChange');
    }

    public function test_superadmin_can_reset_another_admins_password(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole('admin');
        $superadmin->forceFill(['is_superadmin' => true])->save();
        $otherAdmin = User::factory()->create(['is_active' => true, 'phone_number' => '628123456789']);
        $otherAdmin->assignRole('admin');

        $this->actingAs($superadmin);

        Livewire::test(ViewUser::class, ['record' => $otherAdmin->getKey()])
            ->callAction('resetPassword')
            ->assertHasNoActionErrors();

        $this->assertTrue($otherAdmin->fresh()->password_change_required);
    }
}
