<?php

use App\Console\Commands\SyncSubmissionPeriods;
use App\Jobs\CheckWaScheduleJob;
use App\Jobs\GeneratePdsaRecordsJob;
use App\Jobs\LockSubmissionPeriodsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(SyncSubmissionPeriods::class)->monthlyOn(1, '00:01');
Schedule::job(new LockSubmissionPeriodsJob())->dailyAt('00:05');
Schedule::job(new CheckWaScheduleJob())->dailyAt('08:00');
Schedule::job(new GeneratePdsaRecordsJob())->cron('5 0 1 1,4,7,10 *');
