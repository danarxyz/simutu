<?php

namespace Tests\Feature\Resources;

use App\Exceptions\PicConflictException;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\UserResource\Pages\CreateUser;
use App\Filament\Admin\Resources\UserResource\Pages\EditUser;
use App\Filament\Admin\Resources\UserResource\Pages\ListUsers;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Services\UnitAssignmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_user_with_role(): void
    {
        Livewire::test(CreateUser::class)
            ->set('data.name', 'Suster Ana')
            ->set('data.nip', '12345678')
            ->set('data.username', 'suster_ana')
            ->set('data.email', 'ana@rs.id')
            ->set('data.password', 'rahasia123')
            ->set('data.password_confirmation', 'rahasia123')
            ->set('data.phone_number', '081234567890')
            ->set('data.roles', 'pengisi_data_unit')
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('username', 'suster_ana')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('pengisi_data_unit'));
    }

    public function test_admin_can_assign_units_to_user(): void
    {
        $unit1 = Unit::factory()->create();
        $unit2 = Unit::factory()->create();

        Livewire::test(CreateUser::class)
            ->set('data.name', 'Perawat Budi')
            ->set('data.nip', '87654321')
            ->set('data.username', 'budi123')
            ->set('data.email', 'budi@rs.id')
            ->set('data.password', 'pass123456')
            ->set('data.password_confirmation', 'pass123456')
            ->set('data.phone_number', '082345678901')
            ->set('data.roles', 'pengisi_data_unit')
            ->set('data.unit_assignments', [
                ['unit_id' => $unit1->id, 'jabatan_ttd' => 'Koordinator Unit A'],
                ['unit_id' => $unit2->id, 'jabatan_ttd' => 'Koordinator Unit B'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('username', 'budi123')->first();
        $this->assertCount(2, $user->units);
        $this->assertEquals('Koordinator Unit A', $user->units->firstWhere('id', $unit1->id)->pivot->jabatan_ttd);
    }

    public function test_admin_can_soft_delete_user(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $user);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_username_must_be_unique(): void
    {
        User::factory()->create(['username' => 'duplikat']);

        Livewire::test(CreateUser::class)
            ->set('data.name', 'Orang Lain')
            ->set('data.username', 'duplikat')
            ->set('data.email', 'lain@rs.id')
            ->set('data.password', 'pass123456')
            ->call('create')
            ->assertHasFormErrors(['username']);
    }

    public function test_deactivate_user_without_unit_does_not_crash(): void
    {
        Queue::fake();
        $user = User::factory()->create(['is_active' => true, 'phone_number' => '6281234567890', 'wa_confirmed_at' => now()]);
        $user->assignRole('pengisi_data_unit');

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->mountAction('deactivate')
            ->set('mountedActions.0.data.reason', 'Sudah tidak bertugas.')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_deactivate_user_with_unit_does_not_crash(): void
    {
        Queue::fake();
        $unit = Unit::factory()->create();
        $user = User::factory()->create(['is_active' => true, 'phone_number' => '6281234567890', 'wa_confirmed_at' => now()]);
        $user->assignRole('pengisi_data_unit');
        $user->units()->attach($unit);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->mountAction('deactivate')
            ->set('mountedActions.0.data.reason', 'Rotasi unit.')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_nip_must_be_unique(): void
    {
        User::factory()->create(['nip' => '12345678']);

        $component = Livewire::test(CreateUser::class)
            ->set('data.name', 'Pegawai Lain')
            ->set('data.username', 'pegawai_lain')
            ->set('data.nip', '12345678')
            ->set('data.password', 'pass123456')
            ->set('data.phone_number', '081234567891')
            ->call('create')
            ->assertHasFormErrors(['nip']);

        // Pastikan label "NIP" (bukan "nIP") muncul di error message
        $errors = $component->errors()->toArray();
        $nipError = is_array($errors['data.nip'] ?? '') ? ($errors['data.nip'][0] ?? '') : ($errors['data.nip'] ?? '');
        $this->assertStringContainsStringIgnoringCase('NIP', $nipError);
    }

    public function test_password_is_nullable_for_existing_user(): void
    {
        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->set('data.name', 'Nama Baru')
            ->set('data.password', null)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Nama Baru']);
    }

    public function test_create_user_fails_if_password_confirmation_mismatch(): void
    {
        Livewire::test(CreateUser::class)
            ->set('data.name', 'Test User')
            ->set('data.nip', '11111111')
            ->set('data.username', 'test_user')
            ->set('data.phone_number', '081111111111')
            ->set('data.roles', 'pengisi_data_unit')
            ->set('data.password', 'password123')
            ->set('data.password_confirmation', 'berbeda456')
            ->call('create')
            ->assertHasFormErrors(['password']);
    }

    public function test_create_user_fails_if_nip_exceeds_10_digits(): void
    {
        Livewire::test(CreateUser::class)
            ->set('data.name', 'Test NIP')
            ->set('data.nip', '12345678901')
            ->set('data.username', 'test_nip')
            ->set('data.phone_number', '081111111112')
            ->set('data.roles', 'pengisi_data_unit')
            ->set('data.password', 'password123')
            ->set('data.password_confirmation', 'password123')
            ->call('create')
            ->assertHasFormErrors(['nip']);
    }

    public function test_create_user_fails_if_jabatan_ttd_missing_for_unit_assignment(): void
    {
        $unit = Unit::factory()->create();

        Livewire::test(CreateUser::class)
            ->set('data.name', 'Test Jabatan')
            ->set('data.nip', '99999999')
            ->set('data.username', 'test_jabatan')
            ->set('data.phone_number', '081111111113')
            ->set('data.roles', 'pengisi_data_unit')
            ->set('data.password', 'password123')
            ->set('data.password_confirmation', 'password123')
            ->set('data.unit_assignments', [
                ['unit_id' => $unit->id, 'jabatan_ttd' => ''],
            ])
            ->call('create')
            ->assertHasFormErrors(['unit_assignments.0.jabatan_ttd']);
    }

    public function test_edit_user_allows_empty_jabatan_ttd_for_unit_assignment(): void
    {
        $unit = Unit::factory()->create();
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');
        $user->units()->attach($unit->id, ['jabatan_ttd' => 'Koordinator Lama']);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->set('data.unit_assignments', [
                ['unit_id' => $unit->id, 'jabatan_ttd' => ''],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($user->fresh()->units->firstWhere('id', $unit->id)->pivot->jabatan_ttd);
    }

    public function test_superadmin_flag_is_cleared_when_admin_role_is_removed(): void
    {
        $this->admin->forceFill(['is_superadmin' => true])->save();

        Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
            ->set('data.roles', 'manajemen')
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $this->admin->fresh();
        $this->assertTrue($fresh->hasRole('manajemen'));
        $this->assertFalse($fresh->is_superadmin);
    }

    public function test_superadmin_can_open_another_admins_edit_page(): void
    {
        $this->admin->forceFill(['is_superadmin' => true])->save();
        $otherAdmin = User::factory()->create(['is_active' => true]);
        $otherAdmin->assignRole('admin');

        $this->get(UserResource::getUrl('edit', ['record' => $otherAdmin]))->assertOk();
    }

    public function test_regular_admin_cannot_open_another_admins_edit_page(): void
    {
        $otherAdmin = User::factory()->create(['is_active' => true]);
        $otherAdmin->assignRole('admin');

        $this->get(UserResource::getUrl('edit', ['record' => $otherAdmin]))->assertForbidden();
    }

    public function test_edit_user_does_not_have_manual_reset_password_action(): void
    {
        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');

        $component = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()]);

        $component->assertActionDoesNotExist('resetPassword');
    }

    public function test_unit_assignment_service_prevents_duplicate_pic_per_unit(): void
    {
        $unit = Unit::factory()->create();
        $existingPic = User::factory()->create();
        $existingPic->assignRole('penanggungjawab_unit');
        $existingPic->units()->attach($unit->id, ['jabatan_ttd' => 'Koordinator Lama']);

        $newPic = User::factory()->create();
        $newPic->assignRole('penanggungjawab_unit');

        $this->expectException(PicConflictException::class);

        app(UnitAssignmentService::class)->syncUnits($newPic, [
            ['unit_id' => $unit->id, 'jabatan_ttd' => 'Koordinator Baru'],
        ]);
    }

    public function test_unit_assignment_service_allows_operator_multi_unit(): void
    {
        $unit1 = Unit::factory()->create();
        $unit2 = Unit::factory()->create();

        $existingPic = User::factory()->create();
        $existingPic->assignRole('penanggungjawab_unit');
        $existingPic->units()->attach($unit1->id, ['jabatan_ttd' => 'Koordinator Unit A']);

        $operator = User::factory()->create();
        $operator->assignRole('pengisi_data_unit');

        app(UnitAssignmentService::class)->syncUnits($operator, [
            ['unit_id' => $unit1->id, 'jabatan_ttd' => null],
            ['unit_id' => $unit2->id, 'jabatan_ttd' => null],
        ]);

        $this->assertCount(2, $operator->units);
    }
}
