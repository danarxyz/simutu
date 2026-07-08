<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Models\WaSendLog;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Tries(1)]
#[FailOnTimeout]
class RetryWaMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct(public readonly array $logIds)
    {
        $this->onQueue('wa');
    }

    public function handle(): void
    {
        $perMinute = (int) config('wa.release_per_minute', 6);
        $gap       = (int) ceil(60 / max($perMinute, 1));
        $i = 0;

        WaSendLog::whereIn('id', $this->logIds)
            ->orderBy('id')
            ->chunkById(100, function ($logs) use ($gap, &$i) {
                foreach ($logs as $log) {
                    $retry = WaSendLog::create([
                        'retried_from_log_id'     => $log->id,
                        'wa_notification_rule_id' => $log->wa_notification_rule_id,
                        'unit_id'                 => $log->unit_id,
                        'recipient_phone'         => $log->recipient_phone,
                        'recipient_name'          => $log->recipient_name,
                        'message_sent'            => $log->message_sent,
                        'status'                  => 'pending',
                    ]);

                    SendWaMessageJob::dispatch($retry->id, $log->recipient_phone, $log->message_sent)
                        ->delay(now()->addSeconds($i * $gap));
                    $i++;
                }
            });
    }

    public function failed(?\Throwable $exception): void
    {
        $admins = User::role('admin')->get();

        Notification::make()
            ->title('Retry Pesan WA Gagal')
            ->body('Proses retry pesan WA gagal dijalankan. Periksa dan proses manual jika perlu.')
            ->danger()
            ->sendToDatabase($admins);
    }
}
