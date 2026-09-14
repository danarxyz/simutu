<?php

namespace Tests\Feature\Integrity;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\ListSignatureRoles;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * States that used to fail without telling anyone. Each one looked identical to
 * "nothing happened", which is the worst possible outcome for a non-technical
 * operator: there is nothing to report and nothing to act on.
 */
class SilentFailureTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    /**
     * A file rejected by nginx (413) or dropped by PHP never reaches the
     * component, so no server-side validation error is ever produced. The
     * browser upload events are the only remaining signal.
     */
    public function test_the_upload_slot_reports_a_rejected_file(): void
    {
        $blade = file_get_contents(resource_path('views/livewire/kamus-rs/partials/upload-slot.blade.php'));

        $this->assertStringContainsString(
            'livewire-upload-error',
            $blade,
            'An upload rejected before it reaches PHP must still surface an error.'
        );
        $this->assertStringContainsString('x-text="uploadError"', $blade);
        $this->assertMatchesRegularExpression(
            '/melebihi batas unggah server/',
            $blade,
            'The message must name the likely cause, not just say it failed.'
        );
    }

    public function test_the_upload_error_clears_when_a_new_upload_starts(): void
    {
        $blade = file_get_contents(resource_path('views/livewire/kamus-rs/partials/upload-slot.blade.php'));

        $this->assertStringContainsString('livewire-upload-start', $blade);
        $this->assertStringContainsString('livewire-upload-finish', $blade);
    }

    /**
     * The signer dropdown only lists users who have a signature file. With none
     * uploaded, the create form has no selectable option for a required field,
     * so offering the button leads to a form that can never be saved.
     */
    public function test_signature_slot_creation_is_not_offered_without_an_eligible_signer(): void
    {
        User::factory()->create(['signature_path' => null]);

        $this->assertFalse(SignatureRoleResource::hasEligibleSigners());
    }

    public function test_a_user_with_an_empty_signature_path_does_not_count_as_eligible(): void
    {
        User::factory()->create(['signature_path' => '']);

        $this->assertFalse(
            SignatureRoleResource::hasEligibleSigners(),
            'An empty string is not an uploaded signature; it would print a blank signature block.'
        );
    }

    public function test_a_user_with_an_uploaded_signature_counts_as_eligible(): void
    {
        User::factory()->create(['signature_path' => 'signatures/direktur.png']);

        $this->assertTrue(SignatureRoleResource::hasEligibleSigners());
    }

    public function test_the_signature_list_explains_why_creation_is_unavailable(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'signature_path' => null]);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(ListSignatureRoles::class)
            ->assertSee('berkas tanda tangan')
            ->assertDontSee('Tambah Slot TTD');
    }

    public function test_the_signature_list_offers_creation_once_a_signer_exists(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'signature_path' => 'signatures/admin.png']);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(ListSignatureRoles::class)
            ->assertSee('Tambah Slot TTD');
    }
}
