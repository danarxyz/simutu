<?php

use App\Jobs\CheckWaScheduleJob;
use App\Jobs\CleanupExpiredExportsJob;
use App\Jobs\ExpireRevisionRequestsJob;
use App\Jobs\GenerateAtlRecordsJob;
use App\Jobs\GeneratePdsaRecordsJob;
use App\Jobs\LockSubmissionPeriodsJob;
use App\Jobs\MonitorDiskSpaceJob;
use App\Jobs\MonitorQueueHealthJob;
use App\Jobs\PollWaDevice;
use App\Jobs\ReconcileQueuedWaMessages;
use App\Jobs\ReconcileStuckWaSending;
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

Schedule::exec("timeout 300 {$phpBinary} {$artisan} app:sync-submission-periods")->dailyAt('00:01')->withoutOverlapping();
Schedule::job(new LockSubmissionPeriodsJob)->dailyAt('00:05')->withoutOverlapping();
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
Schedule::job(new ExpireRevisionRequestsJob)->dailyAt('01:00')->withoutOverlapping();
Schedule::exec("timeout 300 {$phpBinary} {$artisan} backup:clean")->dailyAt('02:30')->withoutOverlapping();
Schedule::exec("timeout 1800 {$phpBinary} {$artisan} backup:run")->dailyAt('02:45')->withoutOverlapping();
Schedule::job(new MonitorDiskSpaceJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new MonitorQueueHealthJob)->everyFiveMinutes()->withoutOverlapping();
