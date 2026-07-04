<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\CreateSignatureRole;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\EditSignatureRole;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\ListSignatureRoles;
use App\Models\SignatureRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SignatureRoleResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);

        return $admin;
    }

    public function test_penanggungjawab_unit_cannot_access(): void
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $this->actingAs($manager);

        $this->assertFalse(SignatureRoleResource::canAccess());
    }

    public function test_admin_can_list_signature_roles(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create();

        SignatureRole::create([
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'user_id' => $signer->id,
            'applies_to' => 'all',
            'sort_order' => 1,
        ]);

        Livewire::test(ListSignatureRoles::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_admin_can_create_signature_role(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create(['signature_path' => 'signatures/dummy.png']);

        Livewire::test(CreateSignatureRole::class)
            ->set('data.slot', 'mengetahui')
            ->set('data.label_jabatan', 'Direktur')
            ->set('data.user_id', $signer->id)
            ->set('data.applies_to', 'all')
            ->set('data.sort_order', 2)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('signature_roles', [
            'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur',
            'user_id' => $signer->id,
        ]);
    }

    public function test_slot_must_be_lowercase_with_underscores(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create();

        Livewire::test(CreateSignatureRole::class)
            ->set('data.slot', 'Kode Salah!')
            ->set('data.label_jabatan', 'Direktur')
            ->set('data.user_id', $signer->id)
            ->set('data.applies_to', 'all')
            ->set('data.sort_order', 1)
            ->call('create')
            ->assertHasFormErrors(['slot']);
    }

    public function test_slot_must_be_unique_within_same_applies_to(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create();

        SignatureRole::create([
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'user_id' => $signer->id,
            'applies_to' => 'all',
            'sort_order' => 1,
        ]);

        Livewire::test(CreateSignatureRole::class)
            ->set('data.slot', 'verifikasi')
            ->set('data.label_jabatan', 'Duplikat')
            ->set('data.user_id', $signer->id)
            ->set('data.applies_to', 'all')
            ->set('data.sort_order', 2)
            ->call('create')
            ->assertHasFormErrors(['slot']);
    }

    public function test_slot_can_repeat_across_different_applies_to(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create();

        SignatureRole::create([
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'user_id' => $signer->id,
            'applies_to' => 'unit',
            'sort_order' => 1,
        ]);

        Livewire::test(CreateSignatureRole::class)
            ->set('data.slot', 'verifikasi')
            ->set('data.label_jabatan', 'Direktur RS')
            ->set('data.user_id', $signer->id)
            ->set('data.applies_to', 'rs')
            ->set('data.sort_order', 1)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('signature_roles', ['slot' => 'verifikasi', 'applies_to' => 'rs']);
    }

    public function test_admin_can_edit_signature_role(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create();
        $role = SignatureRole::create([
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'user_id' => $signer->id,
            'applies_to' => 'all',
            'sort_order' => 1,
        ]);

        Livewire::test(EditSignatureRole::class, ['record' => $role->getRouteKey()])
            ->set('data.label_jabatan', 'Ka. Komite Mutu RS')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('signature_roles', ['id' => $role->id, 'label_jabatan' => 'Ka. Komite Mutu RS']);
    }

    public function test_admin_can_delete_signature_role(): void
    {
        $this->actingAsAdmin();
        $signer = User::factory()->create();
        $role = SignatureRole::create([
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'user_id' => $signer->id,
            'applies_to' => 'all',
            'sort_order' => 1,
        ]);

        Livewire::test(ListSignatureRoles::class)
            ->callTableAction('delete', $role);

        $this->assertDatabaseMissing('signature_roles', ['id' => $role->id]);
    }
}
