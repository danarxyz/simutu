<?php

namespace Tests\Feature\Services;

use App\Enums\ExportStatus;
use App\Filament\Concerns\HasSignModalPreview;
use App\Jobs\RenderSignedPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use App\Services\SignatureSigningService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SignatureSigningServiceTest extends TestCase
{
    use RefreshDatabase;

    private SignatureSigningService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->service = app(SignatureSigningService::class);
    }

    private function signature(User $assignee): ExportSignature
    {
        $export = Export::factory()->create([
            'user_id' => $assignee->id,
            'status' => ExportStatus::Ready,
        ]);

        return ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $assignee->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Verifikator',
        ]);
    }

    public function test_non_admin_cannot_sign_another_users_slot(): void
    {
        $assignee = User::factory()->create();
        $other = User::factory()->create();
        $signature = $this->signature($assignee);

        $this->assertNull($this->service->sign($signature->id, $other));
        $this->assertNull($signature->fresh()->signed_at);
        Queue::assertNothingPushed();
    }

    public function test_admin_cannot_sign_a_slot_without_assignee(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $signature = $this->signature(User::factory()->create());
        $signature->update(['user_id' => null]);

        $this->assertNull($this->service->sign($signature->id, $admin));
        $this->assertNull($signature->fresh()->signed_at);
        $this->assertStringContainsString('belum punya penanda tangan', (string) $this->service->unavailableReason($signature->id, $admin));
        Queue::assertNothingPushed();
    }

    public function test_unavailable_reason_names_rendering_state(): void
    {
        $assignee = User::factory()->create();
        $signature = $this->signature($assignee);
        $signature->export->update(['status' => ExportStatus::Rendering]);

        $this->assertStringContainsString('sedang diproses', (string) $this->service->unavailableReason($signature->id, $assignee));
    }

    public function test_unavailable_reason_is_null_for_a_signable_slot(): void
    {
        $assignee = User::factory()->create();
        $signature = $this->signature($assignee);

        $this->assertNull($this->service->unavailableReason($signature->id, $assignee));
    }

    public function test_request_rerender_queues_render_for_signed_ready_export(): void
    {
        $assignee = User::factory()->create();
        $signature = $this->signature($assignee);
        $signature->update(['signed_at' => now(), 'signed_by_id' => $assignee->id]);

        $this->assertTrue($this->service->requestRerender($signature->export_id));

        $this->assertSame(ExportStatus::Rendering, $signature->export->fresh()->status);
        $this->assertNotNull($signature->fresh()->signed_at);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    public function test_request_rerender_refuses_export_without_signatures_or_while_rendering(): void
    {
        $assignee = User::factory()->create();
        $unsigned = $this->signature($assignee);

        $this->assertFalse($this->service->requestRerender($unsigned->export_id));

        $rendering = $this->signature($assignee);
        $rendering->update(['signed_at' => now(), 'signed_by_id' => $assignee->id]);
        $rendering->export->update(['status' => ExportStatus::Rendering]);

        $this->assertFalse($this->service->requestRerender($rendering->export_id));
        Queue::assertNothingPushed();
    }

    public function test_replay_is_rejected_and_render_is_dispatched_once(): void
    {
        $assignee = User::factory()->create();
        $signature = $this->signature($assignee);

        $this->assertNotNull($this->service->sign($signature->id, $assignee));
        $this->assertNull($this->service->sign($signature->id, $assignee));

        $fresh = $signature->fresh();
        $this->assertSame($assignee->id, $fresh->signed_by_id);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    public function test_queue_outage_keeps_durable_rendering_marker_for_recovery(): void
    {
        $assignee = User::factory()->create();
        $signature = $this->signature($assignee);
        $dispatcher = $this->mock(Dispatcher::class);
        $dispatcher->shouldReceive('dispatch')
            ->once()
            ->withArgs(fn (object $job): bool => $job instanceof RenderSignedPdfJob)
            ->andThrow(new RuntimeException('synthetic queue outage'));

        $this->assertNotNull($this->service->sign($signature->id, $assignee));
        $this->assertNotNull($signature->fresh()->signed_at);
        $this->assertSame(ExportStatus::Rendering, $signature->export->fresh()->status);
    }

    public function test_five_wrong_passwords_lock_account_across_slots(): void
    {
        $user = User::factory()->create(['failed_login_attempts' => 0]);

        foreach (range(1, 4) as $attempt) {
            $this->assertSame(
                SignatureSigningService::PASSWORD_INVALID,
                $this->service->confirmPassword($user, 'wrong-'.$attempt),
            );
        }

        $this->assertSame(
            SignatureSigningService::PASSWORD_LOCKED,
            $this->service->confirmPassword($user, 'wrong-5'),
        );
        $this->assertTrue($user->fresh()->isSoftLocked());

        $this->assertSame(
            SignatureSigningService::PASSWORD_LOCKED,
            $this->service->confirmPassword($user, 'password'),
        );
    }

    public function test_successful_confirmation_clears_failure_counter_without_changing_last_login(): void
    {
        $user = User::factory()->create([
            'failed_login_attempts' => 2,
            'last_login_at' => now()->subDay(),
        ]);
        $before = $user->last_login_at;

        $this->assertNull($this->service->confirmPassword($user, 'password'));

        $fresh = $user->fresh();
        $this->assertSame(0, $fresh->failed_login_attempts);
        $this->assertTrue($before->equalTo($fresh->last_login_at));
    }

    public function test_locked_account_cannot_bypass_lock_with_correct_password(): void
    {
        $softLocked = User::factory()->softLocked()->create();
        $hardLocked = User::factory()->create([
            'lock_type' => 'hard',
            'locked_at' => now(),
        ]);

        $this->assertSame(
            SignatureSigningService::PASSWORD_LOCKED,
            $this->service->confirmPassword($softLocked, 'password'),
        );
        $this->assertSame(
            SignatureSigningService::PASSWORD_LOCKED,
            $this->service->confirmPassword($hardLocked, 'password'),
        );
    }

    public function test_deactivated_user_cannot_confirm_or_sign_with_surviving_session(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $signature = $this->signature($user);

        $this->assertSame(
            SignatureSigningService::PASSWORD_LOCKED,
            $this->service->confirmPassword($user, 'password'),
        );
        $this->assertNull($this->service->sign($signature->id, $user));
        $this->assertNull($signature->fresh()->signed_at);
        Queue::assertNothingPushed();
    }

    public function test_modal_preview_hides_another_users_signature_metadata(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create(['name' => 'Nama Rahasia Penanda Tangan']);
        $signature = $this->signature($other);
        $this->actingAs($viewer);

        $probe = new class
        {
            use HasSignModalPreview;

            public function renderFor(int $signatureId): string
            {
                return (string) $this->buildSignModalContentFromSignature(['signatureId' => $signatureId]);
            }
        };

        $html = $probe->renderFor($signature->id);
        $this->assertStringNotContainsString('Nama Rahasia Penanda Tangan', $html);
        $this->assertStringNotContainsString('Verifikator', $html);
    }

    public function test_signature_response_is_not_cached_on_shared_workstation(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['signature_path' => 'signatures/test.png']);
        Storage::disk('local')->put('signatures/test.png', 'synthetic-image');

        $response = $this->actingAs($user)
            ->get(route('private.signature', $user))
            ->assertOk();

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
    }
}
