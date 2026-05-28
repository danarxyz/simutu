<?php

namespace App\Jobs;

use App\Models\WaSendLog;
use App\Exceptions\FonnteRateLimitException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\ThrottlesExceptions;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class SendWaMessageJob implements ShouldQueue, PreparesForDispatch
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $logId,
        public readonly string $phone,
        public readonly string $message,
    ) {
        $this->onQueue('wa');
    }

    public function prepareForDispatch(): bool
    {
        if (empty($this->phone) || empty($this->message)) {
            return false;
        }

        return WaSendLog::where('id', $this->logId)->exists();
    }

    public function handle(): void
    {
        $log = WaSendLog::find($this->logId);

        if (! $log) {
            return;
        }

        try {
            $response = Http::timeout(15)->withHeaders([
                'Authorization' => config('services.fonnte.token'),
            ])->post(config('services.fonnte.url'), [
                'target'      => $this->phone,
                'message'     => $this->message,
                'countryCode' => '62', // Indonesia country code
            ]);
        } catch (ConnectionException $e) {
            $log->update(['status' => 'failed', 'error_message' => 'connection_error: ' . $e->getMessage()]);
            throw $e;
        }

        if ($response->status() === 429) {
            $retryAfter = (int) $response->header('Retry-After') ?: 60;
            $log->update(['status' => 'failed', 'error_message' => 'rate_limit_exceeded']);
            throw new FonnteRateLimitException("Fonnte API rate limit exceeded", $retryAfter);
        }

        if ($response->successful() && ($response->json('status') === true)) {
            $log->update(['status' => 'sent', 'sent_at' => now()]);
        } else {
            $errorMsg = $response->json('reason') ?? $response->body();
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            throw new \RuntimeException("Fonnte API error: {$errorMsg}");
        }
    }

    public function middleware(): array
    {
        return [
            (new ThrottlesExceptions(maxAttempts: 3, decaySeconds: 60))
                ->backoff(fn (\Throwable $e) => $e instanceof FonnteRateLimitException
                    ? $e->retryAfter()
                    : 10
                )
        ];
    }
}
