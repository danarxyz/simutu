<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\ChangePassword;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_change_password_page_requires_auth(): void
    {
        $this->get('/admin/change-password')->assertRedirect('/login');
    }

    public function test_user_not_requiring_change_is_redirected_away(): void
    {
        $user = User::factory()->create(['password_change_required' => false, 'is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)
            ->get('/admin/change-password')
            ->assertRedirect('/admin');
    }

    public function test_user_requiring_change_sees_form(): void
    {
        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)
            ->get('/admin/change-password')
            ->assertOk()
            ->assertSee('Ganti Password')
            ->assertDontSee('Change Password');
    }

    public function test_kolom_password_memakai_pembungkus_input_filament(): void
    {
        // Kelas fi-input tanpa fi-input-wrp menghapus garis tepi dan latar,
        // sehingga kolom isian tidak terlihat sama sekali di halaman.
        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');

        $html = $this->actingAs($user)->get('/admin/change-password')->assertOk()->getContent();

        $passwordInputs = substr_count($html, 'type="password"');
        $this->assertGreaterThanOrEqual(2, $passwordInputs);
        $this->assertSame($passwordInputs, preg_match_all('/class="fi-input-wrp[ "]/', $html));
    }

    public function test_change_password_enforces_the_configured_minimum_length(): void
    {
        $min = (int) config('auth.password_min_length');

        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        // Satu karakter di bawah batas harus ditolak.
        $tooShort = str_repeat('a', $min - 1);

        Livewire::test(ChangePassword::class)
            ->set('new_password', $tooShort)
            ->set('new_password_confirmation', $tooShort)
            ->call('save')
            ->assertHasErrors(['new_password']);
    }

    public function test_change_password_accepts_exactly_the_configured_minimum_length(): void
    {
        // Menguji batasnya dari kedua sisi. Tanpa ini, aturan yang tidak sengaja
        // dinaikkan tetap lolos karena test di atas hanya menguji yang terlalu pendek.
        $min = (int) config('auth.password_min_length');

        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        $atLimit = str_repeat('a', $min);

        Livewire::test(ChangePassword::class)
            ->set('new_password', $atLimit)
            ->set('new_password_confirmation', $atLimit)
            ->call('save')
            ->assertHasNoErrors(['new_password']);
    }

    public function test_change_password_requires_confirmation_match(): void
    {
        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('new_password', 'newpassword123')
            ->set('new_password_confirmation', 'differentpassword')
            ->call('save')
            ->assertHasErrors(['new_password']);
    }

    public function test_successful_change_clears_password_change_required(): void
    {
        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('new_password', 'mynewpassword123')
            ->set('new_password_confirmation', 'mynewpassword123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($user->fresh()->password_change_required);
    }

    public function test_successful_change_sets_password_changed_at(): void
    {
        $user = User::factory()->passwordChangeRequired()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        $this->assertNull($user->password_changed_at);

        Livewire::test(ChangePassword::class)
            ->set('new_password', 'mynewpassword123')
            ->set('new_password_confirmation', 'mynewpassword123')
            ->call('save');

        $this->assertNotNull($user->fresh()->password_changed_at);
    }

    public function test_cannot_reuse_temp_password(): void
    {
        $tempPassword = 'SIMTMP382741';
        $user = User::factory()->create([
            'is_active' => true,
            'password' => $tempPassword,
            'password_change_required' => true,
            'temp_password_set_at' => now(),
            'temp_password_expires_at' => now()->addDays(30),
        ]);
        $user->assignRole('admin');
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('new_password', $tempPassword)
            ->set('new_password_confirmation', $tempPassword)
            ->call('save')
            ->assertHasErrors(['new_password']);
    }

    public function test_force_change_requires_current_password(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password_change_required' => true,
            'temp_password_set_at' => null,
        ]);
        $user->assignRole('admin');
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('current_password', 'wrongpassword')
            ->set('new_password', 'mynewpassword123')
            ->set('new_password_confirmation', 'mynewpassword123')
            ->call('save')
            ->assertHasErrors(['current_password']);
    }
}
