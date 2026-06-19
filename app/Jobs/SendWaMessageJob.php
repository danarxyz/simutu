<?php

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaFailureClassifier;
use App\Services\WaQuotaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class SendWaMessageJob implements PreparesForDispatch, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public array $backoff = [10, 60, 300];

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

    public function handle(FonnteApiService $fonnte, WaQuotaService $quotaService): void
    {
        $log = WaSendLog::find($this->logId);

        if (! $log) {
            return;
        }

        if (in_array($log->status, ['queued', 'sent', 'cancelled', 'failed'], true)) {
            return;
        }

        if ($log->status === 'sending' && $log->updated_at?->gt(now()->subMinutes(10))) {
            return;
        }

        $breaker = app(WaCircuitBreaker::class);

        if ($breaker->isOpen()) {
            $log->update(['status' => 'held']);
            $breaker->incrementHeld();

            return;
        }

        $log->update(['status' => 'sending', 'error_message' => null]);

        try {
            $result = $fonnte->send($this->phone, $this->message);
        } catch (ConnectionException $e) {
            $log->update(['status' => 'failed', 'error_message' => 'connection_error: '.$e->getMessage()]);
            throw $e;
        }

        if ($result['status'] === true) {
            if (! $log->is_test) {
                $quotaService->increment();
            }

            $fonnteId = $result['id'][0] ?? null;

            $log->update([
                'status' => 'queued',
                'fonnte_message_id' => $fonnteId,
                'sent_at' => now(),
            ]);

            Redis::set('wa_log_last_updated', now()->toISOString());

            $cooldownSeconds = (int) Setting::get(SettingKey::WaCooldownHours) * 3600;
            Redis::setex("wa_cooldown:{$this->phone}", $cooldownSeconds, '1');
        } else {
            $errorMsg = $result['reason'] ?? 'unknown_error';
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            Redis::set('wa_log_last_updated', now()->toISOString());

            if (WaFailureClassifier::shouldTripBreaker($errorMsg)) {
                $breaker->recordFailure();
            }

            throw new \RuntimeException("Fonnte error: {$errorMsg}");
        }
    }
}
