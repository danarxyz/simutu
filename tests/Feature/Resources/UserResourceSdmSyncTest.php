<?php

declare(strict_types=1);

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\UserResource\Pages\CreateUser;
use App\Filament\Admin\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use App\Services\SdmProfileMapper;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class UserResourceSdmSyncTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sdm.url' => 'http://sdm.test',
            'services.sdm.public_url' => 'http://sdm.public.test',
            'services.sdm.client_key' => 'test-key',
            'services.sdm.client_name' => 'simutu',
        ]);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_choosing_an_employee_fills_the_empty_fields_from_sdm(): void
    {
        $this->fakeFind(770, $this->profile(['id' => 770]));

        Livewire::test(CreateUser::class)
            ->set('data.sdm_user_id', 770)
            ->assertSet('data.name', 'Budi Santoso')
            ->assertSet('data.username', 'budi')
            ->assertSet('data.nip', '22041530')
            ->assertSet('data.email', 'budi@example.com')
            // 0 di depan dinormalkan ke 62, sama seperti isian manual.
            ->assertSet('data.phone_number', '628123456789');
    }

    public function test_sync_does_not_overwrite_what_the_admin_already_typed(): void
    {
        $this->fakeFind(771, $this->profile(['id' => 771]));

        Livewire::test(CreateUser::class)
            ->set('data.name', 'Nama Dari Admin')
            ->set('data.sdm_user_id', 771)
            ->assertSet('data.name', 'Nama Dari Admin')
            ->assertSet('data.nip', '22041530');
    }

    public function test_linked_account_is_created_without_a_password_field(): void
    {
        $this->fakeFind(772, $this->profile(['id' => 772]));

        Livewire::test(CreateUser::class)
            ->set('data.sdm_user_id', 772)
            ->set('data.roles', 'pengisi_data_unit')
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('sdm_user_id', 772)->first();

        $this->assertNotNull($user);
        $this->assertSame('sdm', $user->auth_provider);
        $this->assertTrue($user->isLinkedToSdm());
        // Password terisi acak dan tidak pernah diberitahukan: akun ini masuk
        // lewat SSO, tapi kolomnya NOT NULL.
        $this->assertNotEmpty($user->password);
    }

    public function test_manual_account_still_requires_a_password(): void
    {
        Livewire::test(CreateUser::class)
            ->set('data.name', 'Suster Ani')
            ->set('data.username', 'suster_ani')
            ->set('data.nip', '12345678')
            ->set('data.phone_number', '081234567890')
            ->set('data.roles', 'pengisi_data_unit')
            ->call('create')
            ->assertHasFormErrors(['password' => 'required']);
    }

    public function test_existing_account_can_be_linked_from_the_edit_form(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['pengisi_data_unit']);

        $this->fakeFind(773, $this->profile(['id' => 773]));

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.sdm_user_id', 773)
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame(773, (int) $user->sdm_user_id);
        $this->assertSame('sdm', $user->auth_provider);
    }

    public function test_unlinking_puts_the_account_back_on_local_login(): void
    {
        $user = User::factory()->create(['sdm_user_id' => 774, 'auth_provider' => 'sdm']);
        $user->syncRoles(['pengisi_data_unit']);

        Http::fake(['sdm.test/*' => Http::response(['user' => $this->profile(['id' => 774])])]);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.sdm_user_id', null)
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertNull($user->sdm_user_id);
        $this->assertSame('local', $user->auth_provider);
    }

    public function test_unlinking_with_a_new_password_lets_the_account_log_in_with_it(): void
    {
        $user = User::factory()->create(['sdm_user_id' => 776, 'auth_provider' => 'sdm']);
        $user->syncRoles(['pengisi_data_unit']);

        Http::fake(['sdm.test/*' => Http::response(['user' => $this->profile(['id' => 776])])]);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.sdm_user_id', null)
            ->set('data.password', 'PasswordBaru123')
            ->set('data.password_confirmation', 'PasswordBaru123')
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertNull($user->sdm_user_id);
        $this->assertTrue(Hash::check('PasswordBaru123', $user->password));
        // Admin tahu password akun orang lain, jadi pemiliknya wajib menggantinya.
        $this->assertTrue($user->password_change_required);
    }

    public function test_admin_setting_their_own_password_is_not_forced_to_change_it(): void
    {
        $this->admin->forceFill(['sdm_user_id' => 777, 'auth_provider' => 'sdm'])->save();

        Http::fake(['sdm.test/*' => Http::response(['user' => $this->profile(['id' => 777])])]);

        Livewire::test(EditUser::class, ['record' => $this->admin->getKey()])
            ->set('data.sdm_user_id', null)
            ->set('data.password', 'PasswordSaya123')
            ->set('data.password_confirmation', 'PasswordSaya123')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->admin->refresh();

        $this->assertTrue(Hash::check('PasswordSaya123', $this->admin->password));
        $this->assertFalse($this->admin->password_change_required);
    }

    public function test_leaving_the_password_empty_on_edit_keeps_the_old_one(): void
    {
        $user = User::factory()->create(['password' => 'PasswordLama123']);
        $user->syncRoles(['pengisi_data_unit']);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.name', 'Nama Baru')
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('Nama Baru', $user->name);
        $this->assertTrue(Hash::check('PasswordLama123', $user->password));
        $this->assertFalse((bool) $user->password_change_required);
    }

    public function test_new_password_on_edit_needs_a_matching_confirmation(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['pengisi_data_unit']);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.password', 'PasswordBaru123')
            ->call('save')
            ->assertHasFormErrors(['password_confirmation' => 'required']);
    }

    public function test_employees_already_linked_elsewhere_are_not_offered(): void
    {
        User::factory()->create(['sdm_user_id' => 775, 'auth_provider' => 'sdm']);

        $taken = app(SdmProfileMapper::class)->takenSdmUserIds();

        $this->assertContains(775, $taken);
        // Akun yang sedang diedit tidak dianggap bentrok dengan dirinya sendiri.
        $this->assertNotContains(
            775,
            app(SdmProfileMapper::class)->takenSdmUserIds(User::where('sdm_user_id', 775)->value('id')),
        );
    }

    public function test_sdm_section_is_hidden_when_sso_is_not_configured(): void
    {
        config(['services.sdm.client_key' => '']);

        Livewire::test(CreateUser::class)
            ->assertDontSee('Pegawai di Sistem SDM');
    }

    /** @param array<string, mixed> $profile */
    private function fakeFind(int $id, array $profile): void
    {
        Http::fake([
            "sdm.test/api/v2/employees/{$id}" => Http::response(['user' => $profile]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function profile(array $overrides = []): array
    {
        return array_merge([
            'id' => 123,
            'nip' => '22041530',
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '08123456789',
            'is_active' => true,
            'unit' => ['id' => 'uuid-igd', 'name' => 'IGD', 'slug' => 'igd'],
        ], $overrides);
    }
}
