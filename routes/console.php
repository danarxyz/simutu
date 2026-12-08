<?php

use App\Enums\SettingKey;
use App\Jobs\CheckWaScheduleJob;
use App\Jobs\CleanupExpiredExportsJob;
use App\Jobs\ExpireRevisionRequestsJob;
use App\Jobs\GenerateAtlRecordsJob;
use App\Jobs\GeneratePdsaRecordsJob;
use App\Jobs\HeartbeatJob;
use App\Jobs\LockSubmissionPeriodsJob;
use App\Jobs\MonitorDiskSpaceJob;
use App\Jobs\MonitorQueueHealthJob;
use App\Jobs\PollWaDevice;
use App\Jobs\ReconcileQueuedWaMessages;
use App\Jobs\ReconcileStuckSignatureRenders;
use App\Jobs\ReconcileStuckWaSending;
use App\Jobs\SendDailyInputReminderJob;
use App\Models\Setting;
use App\Services\TrainingModeService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Illuminate\Console\Scheduling\Event tidak punya ->timeout() bawaan (beda dari job
// Horizon yang punya $timeout sendiri). Command mentah ini jalan langsung di proses
// container scheduler; kalau hang, tidak ada yang membunuhnya otomatis. Bungkus pakai
// utility `timeout` level OS supaya tetap dibatasi meski Laravel tidak menyediakannya.
$phpBinary = PHP_BINARY;
$artisan = base_path('artisan');

// Mode Latihan menahan tiga tugas di bawah. Penguncian periode karena sesi bisa
// melewati tengah malam dan peserta mendadak tidak bisa menyimpan; backup:run dan
// backup:clean karena keduanya menimpa retensi dengan arsip berisi data latihan —
// justru arsip yang dipakai untuk pulih kalau sesi kacau. Pengingat input harian
// sengaja TIDAK ditahan: itu bagian yang ingin dilatih.
//
// rescue() dipakai karena berkas ini ikut dimuat saat `artisan migrate` pertama,
// ketika tabel settings belum ada.
$modeLatihan = fn (): bool => rescue(
    fn (): bool => app(TrainingModeService::class)->isActive(),
    false,
    report: false,
);

Schedule::exec("timeout 300 {$phpBinary} {$artisan} app:sync-submission-periods")->dailyAt('00:01')->withoutOverlapping();
Schedule::job(new LockSubmissionPeriodsJob)->dailyAt('00:05')->withoutOverlapping()->skip($modeLatihan);
Schedule::job(new GenerateAtlRecordsJob)->dailyAt('00:10')->withoutOverlapping();
Schedule::job(new GeneratePdsaRecordsJob)->dailyAt('00:15')->withoutOverlapping();
Schedule::job(new CheckWaScheduleJob)->dailyAt('08:00')->withoutOverlapping();
Schedule::exec("timeout 60 {$phpBinary} {$artisan} horizon:snapshot")->everyFiveMinutes();
Schedule::exec("timeout 600 {$phpBinary} {$artisan} activitylog:clean --days=365")->monthly()->withoutOverlapping();
Schedule::exec('timeout 300 '.$phpBinary.' '.$artisan.' model:prune --model="'.DatabaseNotification::class.'"')->weekly()->withoutOverlapping();
Schedule::job(new CleanupExpiredExportsJob)->dailyAt('02:00')->withoutOverlapping();
Schedule::job(new PollWaDevice)->everyMinute()->withoutOverlapping();
Schedule::job(new ReconcileStuckWaSending)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ReconcileQueuedWaMessages)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ReconcileStuckSignatureRenders)->everyMinute()->withoutOverlapping();
Schedule::job(new ExpireRevisionRequestsJob)->dailyAt('01:00')->withoutOverlapping();
Schedule::exec("timeout 300 {$phpBinary} {$artisan} backup:clean")->dailyAt('02:30')->withoutOverlapping()->skip($modeLatihan);
Schedule::exec("timeout 1800 {$phpBinary} {$artisan} backup:run")->dailyAt('02:45')->withoutOverlapping()->skip($modeLatihan);
// Periksa umur & ukuran backup (config backup.monitor_backups). Hasil buruk memicu
// UnhealthyBackupWasFound → NotifyAdminOfBackupProblem → lonceng + WA admin.
Schedule::exec("timeout 300 {$phpBinary} {$artisan} backup:monitor")->dailyAt('07:00')->withoutOverlapping();
Schedule::job(new MonitorDiskSpaceJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new MonitorQueueHealthJob)->everyFiveMinutes()->withoutOverlapping();
// Dead man's switch: ping ke monitor EKSTERNAL. Kalau scheduler, Redis, atau Horizon
// mati, ping berhenti dan monitor luar yang berteriak — alert internal di atas ikut
// mati bersama mereka. No-op selama HEARTBEAT_URL kosong.
Schedule::job(new HeartbeatJob)->everyFiveMinutes()->withoutOverlapping();

// Jam pengingat dapat digeser admin lewat Pengaturan. Dibaca lewat rescue() karena
// berkas ini ikut dimuat saat `artisan migrate` pertama kali, ketika tabel settings
// belum ada dan kegagalan di sini akan menggagalkan boot container.
$reminderHour = fn (SettingKey $key): int => rescue(fn () => (int) Setting::get($key), (int) $key->default(), report: false);

Schedule::job(new SendDailyInputReminderJob('pertama'))
    ->dailyAt(sprintf('%02d:00', $reminderHour(SettingKey::PushReminderFirstHour)))
    ->withoutOverlapping();
Schedule::job(new SendDailyInputReminderJob('kedua'))
    ->dailyAt(sprintf('%02d:00', $reminderHour(SettingKey::PushReminderSecondHour)))
    ->withoutOverlapping();
