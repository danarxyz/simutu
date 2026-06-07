<?php

namespace App\Jobs;

use App\Services\FonnteApiService;
use App\Services\Wa\WaCircuitBreaker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class PollFonnteDevice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(FonnteApiService $fonnte, WaCircuitBreaker $breaker): void
    {
        try {
            $profile = $fonnte->getDeviceProfile();
        } catch (\Throwable) {
            return;
        }

        $connected = ($profile['status'] ?? false) === true;

        if ($connected) {
            Redis::set('wa:device:last_seen_at', now()->timestamp);
            Redis::set('wa:device:status', 'connected');
            if (isset($profile['quota'])) {
                Redis::set('wa:quota:fonnte_remaining', (int) $profile['quota']);
            }
        } else {
            Redis::set('wa:device:status', 'disconnected');
            $breaker->open('poll:device_not_connected');
        }
    }
}
