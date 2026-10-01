<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dead man's switch untuk monitor eksternal.
 *
 * Semua alert internal (MonitorDiskSpaceJob, MonitorQueueHealthJob, backup)
 * berjalan lewat scheduler, Redis, dan Horizon milik SIMUTU sendiri, sehingga
 * ikut mati ketika salah satunya mati — kasus "Redis mati permanen, antrean
 * macet tanpa alert" di AGENTS.md. Job ini membalik arahnya: ia melapor ke luar
 * tiap 5 menit, dan monitor di luar yang membunyikan alarm ketika laporannya
 * BERHENTI datang.
 *
 * Dijalankan sebagai job antrean (bukan Schedule::call) dengan sengaja: ping
 * yang sampai membuktikan scheduler, Redis, dan worker lane `scheduled`
 * ketiganya hidup sekaligus.
 */
#[Tries(1)]
#[FailOnTimeout]
class HeartbeatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'monitor', 'heartbeat'];
    }

    public function handle(): void
    {
        $url = config('services.heartbeat.url');

        if (blank($url)) {
            return;
        }

        // Kegagalan ping tidak di-throw: tries=1 dan monitor eksternal sudah
        // akan menandai "tidak ada ping" dengan sendirinya. Melempar exception
        // hanya mengisi failed_jobs dan bisa memicu MonitorQueueHealthJob.
        try {
            Http::timeout(10)->connectTimeout(5)->get($url)->throw();
        } catch (Throwable $e) {
            Log::warning('HeartbeatJob: ping ke monitor eksternal gagal', ['error' => $e->getMessage()]);
        }
    }
}
