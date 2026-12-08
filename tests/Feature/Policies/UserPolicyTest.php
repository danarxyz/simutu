<?php

namespace Tests\Feature\Policies;

use App\Models\User;
use App\Policies\UserPolicy;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private UserPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new UserPolicy;
    }

    private function admin(): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('admin');

        return $u;
    }

    private function operator(): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('pengisi_data_unit');

        return $u;
    }

    public function test_admin_can_update_non_admin_user(): void
    {
        $admin = $this->admin();
        $operator = $this->operator();

        $this->assertTrue($this->policy->update($admin, $operator));
    }

    public function test_admin_cannot_update_another_admin(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();

        $this->assertFalse($this->policy->update($admin, $otherAdmin));
    }

    public function test_admin_can_update_themselves(): void
    {
        $admin = $this->admin();

        $this->assertTrue($this->policy->update($admin, $admin));
    }

    public function test_admin_can_delete_non_admin_user(): void
    {
        $admin = $this->admin();
        $operator = $this->operator();

        $this->assertTrue($this->policy->delete($admin, $operator));
    }

    public function test_admin_cannot_delete_another_admin(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();

        $this->assertFalse($this->policy->delete($admin, $otherAdmin));
    }

    public function test_admin_cannot_delete_themselves(): void
    {
        $admin = $this->admin();

        $this->assertFalse($this->policy->delete($admin, $admin));
    }

    private function superadmin(): User
    {
        $u = $this->admin();
        $u->forceFill(['is_superadmin' => true])->save();

        return $u;
    }

    public function test_superadmin_can_update_another_admin(): void
    {
        $this->assertTrue($this->policy->update($this->superadmin(), $this->admin()));
    }

    public function test_superadmin_cannot_update_another_superadmin(): void
    {
        $this->assertFalse($this->policy->update($this->superadmin(), $this->superadmin()));
    }

    public function test_admin_cannot_update_a_superadmin(): void
    {
        $this->assertFalse($this->policy->update($this->admin(), $this->superadmin()));
    }

    public function test_superadmin_still_cannot_delete_another_admin(): void
    {
        $this->assertFalse($this->policy->delete($this->superadmin(), $this->admin()));
    }

    public function test_superadmin_flag_without_admin_role_grants_nothing(): void
    {
        $former = $this->operator();
        $former->forceFill(['is_superadmin' => true])->save();

        $this->assertFalse($former->isSuperadmin());
        $this->assertFalse($this->policy->update($former, $this->admin()));
    }

    public function test_is_superadmin_cannot_be_mass_assigned(): void
    {
        $admin = $this->admin();
        $admin->update(['is_superadmin' => true]);

        $this->assertFalse($admin->fresh()->is_superadmin);
    }

    public function test_non_admin_cannot_update_any_user(): void
    {
        $operator = $this->operator();
        $target = $this->operator();

        $this->assertFalse($this->policy->update($operator, $target));
    }
}
