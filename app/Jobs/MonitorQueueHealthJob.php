<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\User;
use App\Services\WaNotificationService;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Deteksi lonjakan job gagal (mis. tries sudah dibatasi, tapi banyak job
 * gagal wajar dalam waktu singkat karena layanan WhatsApp down, DB bermasalah, dll)
 * yang sebelumnya tidak akan ketahuan sampai ada yang cek manual.
 */
#[Tries(1)]
#[FailOnTimeout]
class MonitorQueueHealthJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'monitor', 'queue'];
    }

    public function handle(WaNotificationService $waService): void
    {
        $windowMinutes = (int) Setting::get(SettingKey::FailedJobAlertWindowMinutes);
        $threshold = (int) Setting::get(SettingKey::FailedJobAlertThreshold);

        $recentFailures = DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subMinutes($windowMinutes))
            ->count();

        if ($recentFailures < $threshold) {
            return;
        }

        $this->alert(
            $waService,
            title: 'Banyak Job Gagal',
            message: "{$recentFailures} job gagal dalam {$windowMinutes} menit terakhir (ambang {$threshold}). Cek Horizon dashboard untuk detail.",
            cooldownKey: 'monitor:queue:failed_spike',
        );
    }

    private function alert(WaNotificationService $waService, string $title, string $message, string $cooldownKey): void
    {
        $cooldownMinutes = (int) Setting::get(SettingKey::MonitorAlertCooldownMinutes);

        if (Redis::exists($cooldownKey)) {
            return;
        }

        Redis::setex($cooldownKey, $cooldownMinutes * 60, '1');

        $admins = User::role('admin')->get();

        Notification::make()
            ->title($title)
            ->body($message)
            ->danger()
            ->sendToDatabase($admins);

        $adminPhone = Setting::get(SettingKey::AdminWaNumber);

        if (filled($adminPhone)) {
            $waService->dispatchDirect($adminPhone, "{$title}\n\n{$message}", null, 'system_monitor_queue', force: true);
        }
    }
}
