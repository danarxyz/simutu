<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\User;
use App\Services\WaNotificationService;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;
use Throwable;

/**
 * Kabari admin (lonceng Filament + WA ke AdminWaNumber) saat backup bermasalah.
 *
 * Sebelumnya semua notifikasi spatie/laravel-backup dikosongkan karena SIMUTU
 * tidak punya mailer, sehingga backup bisa gagal berminggu-minggu tanpa ada
 * yang tahu. Kanal spatie (mail/slack/discord) tidak dipakai; event-nya
 * didengarkan langsung dan diteruskan ke jalur yang sama dengan
 * MonitorDiskSpaceJob.
 *
 * Nama method sengaja TIDAK diawali `handle`: Laravel auto-discover listener di
 * app/Listeners berdasarkan method `handle*`, dan listener ini sudah didaftarkan
 * eksplisit di AppServiceProvider. Dengan awalan `handle` setiap kegagalan akan
 * dikirim dua kali.
 *
 * Listener ini TIDAK BOLEH melempar exception: ia berjalan di dalam proses
 * `backup:run` / `backup:monitor`, dan kegagalan mengirim alert tidak boleh
 * ikut menggagalkan atau menutupi hasil backup itu sendiri.
 */
class NotifyAdminOfBackupProblem
{
    /** Cegah alert dobel saat backup:run mencoba ulang (config backup.tries). */
    private const DEDUPE_MINUTES = 30;

    public function __construct(private readonly WaNotificationService $waService) {}

    public function onBackupFailed(BackupHasFailed $event): void
    {
        $this->alert(
            key: 'backup-failed',
            title: 'Backup SIMUTU Gagal',
            message: 'Backup harian gagal: '.$this->short($event->exception->getMessage())
                ."\n\nData hari ini BELUM tercadangkan. Cek log: storage/logs/laravel.log",
        );
    }

    public function onCleanupFailed(CleanupHasFailed $event): void
    {
        $this->alert(
            key: 'backup-cleanup-failed',
            title: 'Pembersihan Backup Lama Gagal',
            message: 'backup:clean gagal: '.$this->short($event->exception->getMessage())
                ."\n\nBackup lama tidak terhapus; pantau sisa disk.",
        );
    }

    public function onUnhealthyBackup(UnhealthyBackupWasFound $event): void
    {
        $reasons = $event->failureMessages
            ->map(fn (array $failure): string => '- '.$this->short($failure['message']))
            ->implode("\n");

        $this->alert(
            key: 'backup-unhealthy',
            title: 'Backup SIMUTU Tidak Sehat',
            message: "Pemeriksaan harian backup menemukan masalah:\n{$reasons}",
        );
    }

    private function alert(string $key, string $title, string $message): void
    {
        // Dicatat lebih dulu dan di luar try: log berkas tetap tertulis walau
        // Redis/DB/WA sedang mati, dan itulah jejak terakhir yang bisa dicari.
        Log::error("{$title}: {$message}");

        try {
            if (! Cache::add("monitor:{$key}", true, now()->addMinutes(self::DEDUPE_MINUTES))) {
                return;
            }

            $admins = User::role('admin')->get();

            Notification::make()
                ->title($title)
                ->body($message)
                ->danger()
                ->sendToDatabase($admins);

            $adminPhone = Setting::get(SettingKey::AdminWaNumber);

            if (filled($adminPhone)) {
                $this->waService->dispatchDirect($adminPhone, "{$title}\n\n{$message}", null, 'system_monitor_backup', force: true);
            }
        } catch (Throwable $e) {
            Log::error('NotifyAdminOfBackupProblem: gagal mengirim alert backup', [
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function short(string $text): string
    {
        return Str::limit(trim($text), 300);
    }
}
