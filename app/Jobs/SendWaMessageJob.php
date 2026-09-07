<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\WaSendLog;
use App\Services\KaiwaApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaFailureClassifier;
use App\Services\Wa\WaMetrics;
use App\Services\WaQuotaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

#[FailOnTimeout]
class SendWaMessageJob implements PreparesForDispatch, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public array $backoff = [10, 60, 300];

    /** Di bawah timeout supervisor-wa (30s, config/horizon.php) supaya job ini yang timeout duluan, bukan dibunuh paksa Horizon. */
    public int $timeout = 20;

    public function __construct(
        public readonly int $logId,
        public readonly string $phone,
        public readonly string $message,
        public bool $allowWhenCircuitOpen = false,
    ) {
        $this->onQueue('wa');
    }

    public function allowWhenCircuitOpen(bool $allow = true): self
    {
        $this->allowWhenCircuitOpen = $allow;

        return $this;
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['wa', "wa-log:{$this->logId}"];
    }

    public function prepareForDispatch(): bool
    {
        if (empty($this->phone) || empty($this->message)) {
            return false;
        }

        return WaSendLog::where('id', $this->logId)->exists();
    }

    public function failed(\Throwable $e): void
    {
        WaSendLog::where('id', $this->logId)
            ->whereNotIn('status', ['queued', 'sent', 'cancelled'])
            ->update([
                'status' => 'failed',
                'error_message' => 'max_retries_exceeded: '.$e->getMessage(),
            ]);
    }

    public function handle(KaiwaApiService $wa, WaQuotaService $quotaService, WaCircuitBreaker $breaker): void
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

        if ($breaker->isOpen() && ! $this->allowWhenCircuitOpen) {
            $log->update(['status' => 'held']);
            $breaker->incrementHeld();

            return;
        }

        $log->update(['status' => 'sending', 'error_message' => null]);

        try {
            $result = $wa->send($this->phone, $this->message);
        } catch (ConnectionException $e) {
            $log->update(['status' => 'failed', 'error_message' => 'connection_error: '.$e->getMessage()]);
            Redis::set('wa_log_last_updated', now()->toISOString());
            WaMetrics::recordFailed();
            $breaker->recordFailure();
            throw $e;
        }

        if ($result['ok']) {
            if (! $log->is_test) {
                $quotaService->increment();
                $quotaService->incrementRecipient($this->phone);
            }

            if ($result['quota_remaining'] !== null) {
                $quotaService->rememberProviderQuota($result['quota_remaining']);
            }

            $log->update([
                'status' => 'queued',
                'provider_message_id' => $result['message_id'],
                'sent_at' => now(),
            ]);

            Redis::set('wa_log_last_updated', now()->toISOString());

            $cooldownSeconds = (int) Setting::get(SettingKey::WaCooldownHours) * 3600;
            Redis::setex("wa_cooldown:{$this->phone}", $cooldownSeconds, '1');
        } else {
            $errorMsg = $result['error'] ?? 'unknown_error';
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            Redis::set('wa_log_last_updated', now()->toISOString());

            if (WaFailureClassifier::shouldTripBreaker($errorMsg)) {
                $breaker->recordFailure();
            }

            throw new \RuntimeException("WhatsApp API error: {$errorMsg}");
        }
    }
}
