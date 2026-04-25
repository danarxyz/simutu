<?php

namespace App\Jobs;

use App\Models\Setting;
use App\Models\SubmissionPeriod;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class LockSubmissionPeriodsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        $graceDays = (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;
        
        $now = now();
        
        // Find open periods and check if they have passed their grace period
        SubmissionPeriod::where('is_open', true)->chunk(100, function ($periods) use ($now, $graceDays) {
            foreach ($periods as $period) {
                // The cutoff date is the start of the next month + grace days
                $cutoffDate = \Carbon\Carbon::create($period->period_year, $period->period_month, 1)
                                ->addMonth()
                                ->addDays($graceDays - 1)
                                ->startOfDay();

                if ($now->greaterThanOrEqualTo($cutoffDate)) {
                    $period->update([
                        'is_open' => false,
                        'locked_at' => $now,
                    ]);
                }
            }
        });
    }
}
