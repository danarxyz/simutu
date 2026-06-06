<?php

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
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

    public int $tries = 3;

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

        try {
            $result = $fonnte->send($this->phone, $this->message);
        } catch (ConnectionException $e) {
            $log->update(['status' => 'failed', 'error_message' => 'connection_error: '.$e->getMessage()]);
            throw $e;
        }

        if (! $log->is_test) {
            $quotaService->increment();
        }

        if ($result['status'] === true) {
            $fonnteId = $result['id'][0] ?? null;

            $log->update([
                'status' => 'queued',
                'fonnte_message_id' => $fonnteId,
                'sent_at' => now(),
            ]);

            if (! $log->is_test) {
                $cooldownSeconds = (int) Setting::get(SettingKey::WaCooldownHours) * 3600;
                Redis::setex("wa_cooldown:{$this->phone}", $cooldownSeconds, '1');
            }
        } else {
            $errorMsg = $result['reason'] ?? 'unknown_error';
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            throw new \RuntimeException("Fonnte error: {$errorMsg}");
        }
    }
}
