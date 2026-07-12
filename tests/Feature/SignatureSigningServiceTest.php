<?php

namespace Tests\Feature;

use App\Enums\ExportStatus;
use App\Jobs\RenderSignedPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use App\Services\SignatureSigningService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureSigningServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_signature_without_uploaded_file_is_blocked_before_state_changes(): void
    {
        Queue::fake();
        Storage::fake('local');

        $user = User::factory()->create(['signature_path' => null]);
        $signature = $this->makeSignature($user);

        $result = app(SignatureSigningService::class)->sign($signature->id, $user, 'password');

        $this->assertFalse($result->eligible);
        $this->assertSame('missing_signature', $result->code);
        $this->assertNull($signature->fresh()->signed_at);
        $this->assertSame(ExportStatus::Ready, $signature->export->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_signature_with_missing_stored_file_is_blocked(): void
    {
        Queue::fake();
        Storage::fake('local');

        $user = User::factory()->create(['signature_path' => 'signatures/missing.png']);
        $signature = $this->makeSignature($user);

        $result = app(SignatureSigningService::class)->sign($signature->id, $user, 'password');

        $this->assertFalse($result->eligible);
        $this->assertSame('signature_processing', $result->code);
        $this->assertNull($signature->fresh()->signed_at);
        Queue::assertNothingPushed();
    }

    public function test_wrong_password_does_not_sign_or_dispatch_render(): void
    {
        Queue::fake();
        Storage::fake('local');
        Storage::disk('local')->put('signatures/user.png', 'image');

        $user = User::factory()->create(['signature_path' => 'signatures/user.png']);
        $signature = $this->makeSignature($user);

        $result = app(SignatureSigningService::class)->sign($signature->id, $user, 'wrong-password');

        $this->assertFalse($result->eligible);
        $this->assertSame('invalid_password', $result->code);
        $this->assertNull($signature->fresh()->signed_at);
        Queue::assertNothingPushed();
    }

    public function test_valid_signature_is_recorded_and_render_is_dispatched_once(): void
    {
        Queue::fake();
        Storage::fake('local');
        Storage::disk('local')->put('signatures/user.png', 'image');

        $user = User::factory()->create(['signature_path' => 'signatures/user.png']);
        $signature = $this->makeSignature($user);
        $service = app(SignatureSigningService::class);

        $firstResult = $service->sign($signature->id, $user, 'password');
        $secondResult = $service->sign($signature->id, $user, 'password');

        $this->assertTrue($firstResult->eligible);
        $this->assertFalse($secondResult->eligible);
        $this->assertSame('already_signed', $secondResult->code);
        $this->assertNotNull($signature->fresh()->signed_at);
        $this->assertSame($user->id, $signature->fresh()->signed_by_id);
        $this->assertSame(ExportStatus::Rendering, $signature->export->fresh()->status);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    public function test_non_admin_cannot_sign_another_users_slot(): void
    {
        Queue::fake();
        Storage::fake('local');
        Storage::disk('local')->put('signatures/signer.png', 'image');

        $signer = User::factory()->create(['signature_path' => 'signatures/signer.png']);
        $otherUser = User::factory()->create();
        $signature = $this->makeSignature($signer);

        $result = app(SignatureSigningService::class)->sign($signature->id, $otherUser, 'password');

        $this->assertFalse($result->eligible);
        $this->assertSame('unauthorized', $result->code);
        $this->assertNull($signature->fresh()->signed_at);
        Queue::assertNothingPushed();
    }

    public function test_admin_can_sign_on_behalf_when_signature_file_is_ready(): void
    {
        Queue::fake();
        Storage::fake('local');
        Storage::disk('local')->put('signatures/signer.png', 'image');

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $signer = User::factory()->create(['signature_path' => 'signatures/signer.png']);
        $signature = $this->makeSignature($signer);

        $result = app(SignatureSigningService::class)->sign($signature->id, $admin, 'password');

        $this->assertTrue($result->eligible);
        $this->assertSame($admin->id, $signature->fresh()->signed_by_id);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    private function makeSignature(User $signer): ExportSignature
    {
        $export = Export::factory()->create([
            'user_id' => $signer->id,
            'status' => ExportStatus::Ready,
        ]);

        return ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $signer->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
        ]);
    }
}
