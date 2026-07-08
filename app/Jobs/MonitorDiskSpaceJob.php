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
use Illuminate\Support\Facades\Redis;

/**
 * Deteksi dini disk hampir penuh dan file log yang membengkak tanpa wajar,
 * supaya insiden seperti 2026-07-07 (ExpireRevisionRequestsJob retry tanpa
 * henti sampai disk 100% penuh, Horizon mati ~13 jam tanpa ketahuan) terpantau
 * dalam hitungan menit, bukan lewat pengecekan manual tidak sengaja.
 */
#[Tries(1)]
#[FailOnTimeout]
class MonitorDiskSpaceJob implements ShouldQueue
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
        return ['scheduler', 'monitor', 'disk'];
    }

    public function handle(WaNotificationService $waService): void
    {
        $total = disk_total_space(base_path());
        $free = disk_free_space(base_path());

        if ($total === false || $free === false || $total <= 0) {
            return;
        }

        $usedPercent = round((($total - $free) / $total) * 100, 1);

        $warnThreshold = (int) Setting::get(SettingKey::DiskUsageWarnPercent);
        $dangerThreshold = (int) Setting::get(SettingKey::DiskUsageDangerPercent);

        $oversizedLog = $this->findOversizedLogFile();

        if ($usedPercent >= $dangerThreshold || $oversizedLog !== null) {
            $message = $oversizedLog !== null
                ? "File log {$oversizedLog['name']} sudah {$oversizedLog['sizeMb']}MB. Disk terpakai {$usedPercent}%. Segera cek dan bersihkan sebelum disk penuh."
                : "Disk terpakai {$usedPercent}% (ambang bahaya {$dangerThreshold}%). Segera bersihkan atau tambah kapasitas.";

            $this->alert($waService, danger: true, title: 'Disk Server Hampir Penuh', message: $message, cooldownKey: 'monitor:disk:danger');

            return;
        }

        if ($usedPercent >= $warnThreshold) {
            $this->alert(
                $waService,
                danger: false,
                title: 'Disk Server Mulai Penuh',
                message: "Disk terpakai {$usedPercent}% (ambang peringatan {$warnThreshold}%). Pantau, belum darurat.",
                cooldownKey: 'monitor:disk:warn',
            );
        }
    }

    /** @return array{name: string, sizeMb: float}|null */
    private function findOversizedLogFile(): ?array
    {
        $thresholdMb = (int) Setting::get(SettingKey::LogFileSizeAlertMb);
        $logPath = storage_path('logs');

        if (! is_dir($logPath)) {
            return null;
        }

        foreach (glob($logPath.'/*.log') ?: [] as $file) {
            $sizeMb = filesize($file) / 1024 / 1024;

            if ($sizeMb >= $thresholdMb) {
                return ['name' => basename($file), 'sizeMb' => round($sizeMb, 1)];
            }
        }

        return null;
    }

    private function alert(WaNotificationService $waService, bool $danger, string $title, string $message, string $cooldownKey): void
    {
        $cooldownMinutes = (int) Setting::get(SettingKey::MonitorAlertCooldownMinutes);

        if (Redis::exists($cooldownKey)) {
            return;
        }

        Redis::setex($cooldownKey, $cooldownMinutes * 60, '1');

        $admins = User::role('admin')->get();

        $notification = Notification::make()->title($title)->body($message);

        if ($danger) {
            $notification->danger();
        } else {
            $notification->warning();
        }

        $notification->sendToDatabase($admins);

        $adminPhone = Setting::get(SettingKey::AdminWaNumber);

        if (filled($adminPhone)) {
            $waService->dispatchDirect($adminPhone, "{$title}\n\n{$message}", null, 'system_monitor_disk', force: true);
        }
    }
}
