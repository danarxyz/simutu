<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Models\Export;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

#[Tries(1)]
#[FailOnTimeout]
class ReconcileStuckSignatureRenders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'export', 'signature-render-reconcile'];
    }

    public function handle(): void
    {
        Export::query()
            ->where('status', ExportStatus::Rendering)
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->orderBy('id')
            ->limit(100)
            ->pluck('id')
            ->each(function (int $exportId): void {
                $claimKey = "signature_render_recovery:{$exportId}";

                // Atomic cooldown: overlapping scheduler ticks or a queue
                // backlog may see the same stale row. Only one tick may enqueue
                // it in this recovery window.
                if (! Cache::add($claimKey, true, now()->addMinutes(15))) {
                    return;
                }

                try {
                    RenderSignedPdfJob::dispatch($exportId);
                } catch (Throwable $exception) {
                    // Queue was unavailable; allow the next scheduler tick to
                    // retry as soon as the queue connection recovers.
                    Cache::forget($claimKey);
                    throw $exception;
                }
            });
    }
}
