<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WaSendLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class ReleaseHeldWaMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $perMinute = (int) config('wa.release_per_minute', 6);
        $gap       = (int) ceil(60 / max($perMinute, 1));

        WaSendLog::where('status', 'held')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(function ($log, int $i) use ($gap): void {
                SendWaMessageJob::dispatch($log->id, $log->recipient_phone, $log->message_sent)
                    ->delay(now()->addSeconds($i * $gap));
                $log->update(['status' => 'pending']);
            });

        Redis::set('wa:breaker:held_count', 0);
    }
}
