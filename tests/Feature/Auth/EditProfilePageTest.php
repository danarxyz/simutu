<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\EditProfile;
use App\Jobs\ProcessSignatureImageJob;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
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
            ->assertOk()
            ->assertSee('fi-sidebar', escape: false)
            ->assertDontSee('fi-simple-layout', escape: false)
            ->assertSee('Kembali ke Beranda');
    }

    public function test_unit_operator_can_view_profile_page(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)
            ->get('/unit/profile')
            ->assertOk()
            ->assertSee('fi-sidebar', escape: false)
            ->assertDontSee('fi-simple-layout', escape: false)
            ->assertSee('Kembali ke Beranda');
    }

    public function test_saving_profile_resets_wa_confirmation_and_dispatches_signature_processing(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'name' => 'Nama Lama',
            'username' => 'profile_user',
            'phone_number' => '628123456789',
            'wa_confirmed_at' => now(),
            'signature_path' => null,
        ]);
        $user->assignRole('pengisi_data_unit');

        Queue::fake();

        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->set('data.name', 'Nama Baru')
            ->set('data.username', 'profile_user')
            ->set('data.phone_number', '081234567890')
            ->set('data.signature_path', ['signatures/profile-user.png'])
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('6281234567890', $user->phone_number);
        $this->assertNull($user->wa_confirmed_at);
        $this->assertSame('signatures/profile-user.png', $user->signature_path);

        Queue::assertPushed(ProcessSignatureImageJob::class);
    }

    public function test_profile_page_cannot_change_password(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'username' => 'profile_user',
            'password' => Hash::make('kata-sandi-lama'),
        ]);
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->assertDontSee('Kata sandi baru')
            ->set('data.password', 'KataSandiBaru#2026')
            ->call('save');

        $user->refresh();

        $this->assertTrue(Hash::check('kata-sandi-lama', $user->password));
    }
}
