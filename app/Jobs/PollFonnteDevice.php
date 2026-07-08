<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\FonnteApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaConnectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

#[Tries(1)]
#[FailOnTimeout]
class PollFonnteDevice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('wa');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['wa', 'fonnte', 'device-poll'];
    }

    public function handle(FonnteApiService $fonnte, WaCircuitBreaker $breaker, WaConnectionService $connection): void
    {
        try {
            $profile = $fonnte->getDeviceProfile();
        } catch (\Throwable $e) {
            Redis::set('wa:device:status', 'disconnected');
            $breaker->open('poll:device_connection_failed');
            \Log::warning('Fonnte device poll failed: '.$e->getMessage());

            return;
        }

        $connected = ($profile['status'] ?? false) === true;

        if ($connected) {
            $connection->rememberDeviceProfile($profile, connected: true);
            $breaker->close();
        } else {
            Redis::set('wa:device:status', 'disconnected');
            $connection->rememberDeviceProfile($profile);
            $breaker->open('poll:device_not_connected');
        }
    }
}
