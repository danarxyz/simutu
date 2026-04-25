<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_is_redirected_to_admin_panel()
    {
        $admin = User::factory()->create(['is_active' => true, 'password' => 'password']);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        
        $response = app(\App\Http\Responses\LoginResponse::class)->toResponse(request());
        
        $this->assertEquals(url('/admin'), $response->getTargetUrl());
    }

    public function test_unit_operator_is_redirected_to_unit_panel()
    {
        $operator = User::factory()->create(['is_active' => true, 'password' => 'password']);
        $operator->assignRole('unit_operator');

        $this->actingAs($operator);
        
        $response = app(\App\Http\Responses\LoginResponse::class)->toResponse(request());
        
        $this->assertEquals(url('/unit'), $response->getTargetUrl());
    }

    public function test_inactive_user_cannot_login()
    {
        $inactive = User::factory()->create(['is_active' => false, 'password' => 'password']);
        $inactive->assignRole('admin');

        Livewire::test(Login::class)
            ->fillForm([
                'username' => $inactive->username,
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['username']);
            
        $this->assertGuest();
    }
}
