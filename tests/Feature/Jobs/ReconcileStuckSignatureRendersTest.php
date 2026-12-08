<?php

namespace Tests\Feature\Jobs;

use App\Enums\ExportStatus;
use App\Jobs\ReconcileStuckSignatureRenders;
use App\Jobs\RenderSignedPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class ReconcileStuckSignatureRendersTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_rendering_export_is_requeued_but_active_render_is_not(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $stale = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Rendering]);
        $active = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Rendering]);
        $stale->forceFill(['updated_at' => now()->subMinutes(6)])->saveQuietly();

        $job = new ReconcileStuckSignatureRenders;
        $job->handle();
        $job->handle();

        Queue::assertPushed(
            RenderSignedPdfJob::class,
            fn (RenderSignedPdfJob $job) => in_array("export:{$stale->id}", $job->tags(), true),
        );
        Queue::assertNotPushed(
            RenderSignedPdfJob::class,
            fn (RenderSignedPdfJob $job) => in_array("export:{$active->id}", $job->tags(), true),
        );
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    public function test_job_uses_single_try_scheduled_lane(): void
    {
        $job = new ReconcileStuckSignatureRenders;

        $this->assertSame('scheduled', $job->queue);
        $this->assertContains('signature-render-reconcile', $job->tags());
    }

    public function test_failed_render_preserves_signature_and_recovery_path(): void
    {
        // Fake only the recovery render. Filament's database notification is
        // itself queueable and must run on the test's sync connection so its
        // durable notification row can be asserted below.
        Queue::fake([RenderSignedPdfJob::class]);
        $user = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Rendering]);
        $signature = ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $user->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Verifikator',
            'signed_at' => now(),
            'signed_by_id' => $user->id,
        ]);
        Cache::put("signature_render_recovery:{$export->id}", true, now()->addMinutes(15));

        (new RenderSignedPdfJob($export->id))->failed(new RuntimeException('synthetic render failure'));

        $this->assertSame(ExportStatus::Rendering, $export->fresh()->status);
        $this->assertNotNull($signature->fresh()->signed_at);
        $this->assertFalse(Cache::has("signature_render_recovery:{$export->id}"));

        $export->forceFill(['updated_at' => now()->subMinutes(6)])->saveQuietly();
        (new ReconcileStuckSignatureRenders)->handle();

        Queue::assertPushed(RenderSignedPdfJob::class, 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $user->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_render_gives_up_after_max_recovery_rounds(): void
    {
        Queue::fake([RenderSignedPdfJob::class]);
        $user = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Rendering]);
        $signature = ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $user->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Verifikator',
            'signed_at' => now(),
            'signed_by_id' => $user->id,
        ]);

        for ($round = 1; $round < RenderSignedPdfJob::MAX_RECOVERY_ROUNDS; $round++) {
            (new RenderSignedPdfJob($export->id))->failed(new RuntimeException('render rusak'));
            $this->assertSame(ExportStatus::Rendering, $export->fresh()->status);
        }

        (new RenderSignedPdfJob($export->id))->failed(new RuntimeException('render rusak'));

        $this->assertSame(ExportStatus::Ready, $export->fresh()->status);
        $this->assertNotNull($signature->fresh()->signed_at);
        $this->assertFalse(Cache::has(RenderSignedPdfJob::failureCounterKey($export->id)));

        // Tidak lagi dijadwalkan ulang karena statusnya bukan Rendering.
        $export->forceFill(['updated_at' => now()->subMinutes(6)])->saveQuietly();
        (new ReconcileStuckSignatureRenders)->handle();
        Queue::assertNothingPushed();
    }

    public function test_failed_job_leaves_export_that_is_no_longer_rendering_alone(): void
    {
        $user = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Superseded]);

        (new RenderSignedPdfJob($export->id))->failed(new RuntimeException('telat'));

        $this->assertSame(ExportStatus::Superseded, $export->fresh()->status);
        $this->assertFalse(Cache::has(RenderSignedPdfJob::failureCounterKey($export->id)));
    }
}
