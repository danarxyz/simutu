<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\KaiwaApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaConnectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

#[Tries(1)]
#[FailOnTimeout]
class PollWaDevice implements ShouldQueue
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
        return ['wa', 'kaiwa', 'device-poll'];
    }

    public function handle(KaiwaApiService $wa, WaCircuitBreaker $breaker, WaConnectionService $connection): void
    {
        if (blank(KaiwaApiService::apiKey()) || blank(KaiwaApiService::deviceId())) {
            return;
        }

        try {
            // /health dibaca dari database KaiwaAI, jadi aman dipanggil tiap menit.
            $health = $wa->getDeviceHealth();
        } catch (\Throwable $e) {
            Redis::set('wa:device:status', 'disconnected');
            $breaker->open('poll:device_connection_failed');
            Log::warning('WA device poll failed: '.$e->getMessage());

            return;
        }

        if ($health['ok'] && $health['connected']) {
            $connection->rememberDeviceProfile($health, connected: true);
            $breaker->close();
        } else {
            Redis::set('wa:device:status', 'disconnected');
            $connection->rememberDeviceProfile($health);
            $breaker->open('poll:device_not_connected');
        }
    }
}
