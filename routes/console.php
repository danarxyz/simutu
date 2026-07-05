<?php

use App\Console\Commands\SyncSubmissionPeriods;
use App\Jobs\CheckWaScheduleJob;
use App\Jobs\CleanupExpiredExportsJob;
use App\Jobs\PollFonnteDevice;
use App\Jobs\ExpireRevisionRequestsJob;
use App\Jobs\GeneratePdsaRecordsJob;
use App\Jobs\GenerateAtlRecordsJob;
use App\Jobs\LockSubmissionPeriodsJob;
use App\Jobs\ReconcileStuckWaSending;
use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(SyncSubmissionPeriods::class)->dailyAt('00:01')->withoutOverlapping();
Schedule::job(new LockSubmissionPeriodsJob())->dailyAt('00:05')->withoutOverlapping();
Schedule::job(new GenerateAtlRecordsJob())->dailyAt('00:10')->withoutOverlapping();
Schedule::job(new GeneratePdsaRecordsJob())->dailyAt('00:15')->withoutOverlapping();
Schedule::job(new CheckWaScheduleJob())->dailyAt('08:00')->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('activitylog:clean --days=365')->monthly()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [DatabaseNotification::class]])->weekly()->withoutOverlapping();
Schedule::job(new CleanupExpiredExportsJob())->dailyAt('02:00')->withoutOverlapping();
Schedule::job(new PollFonnteDevice())->everyMinute()->withoutOverlapping();
Schedule::job(new ReconcileStuckWaSending())->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ExpireRevisionRequestsJob())->dailyAt('01:00')->withoutOverlapping();
Schedule::command('backup:clean')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:45')->withoutOverlapping();
