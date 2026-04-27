<?php

namespace App\Jobs;

use App\Models\WaSendLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class SendWaMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $logId,
        public readonly string $phone,
        public readonly string $message,
    ) {}

    public function handle(): void
    {
        $response = Http::withHeaders([
            'Authorization' => config('services.fonnte.token'),
        ])->post(config('services.fonnte.url'), [
            'target'      => $this->phone,
            'message'     => $this->message,
            'countryCode' => '62',
        ]);

        $log = WaSendLog::find($this->logId);

        if (! $log) {
            return;
        }

        if ($response->successful() && ($response->json('status') === true)) {
            $log->update(['status' => 'sent', 'sent_at' => now()]);
        } else {
            $errorMsg = $response->json('reason') ?? $response->body();
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            throw new \RuntimeException("Fonnte API error: {$errorMsg}");
        }
    }
}
