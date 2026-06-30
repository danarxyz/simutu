<?php

namespace Tests\Feature\Jobs;

use App\Jobs\LockSubmissionPeriodsJob;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LockSubmissionPeriodsJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_locks_submission_periods_past_grace_period()
    {
        // Arrange
        // Current date is mock to May 6th, 2026
        Carbon::setTestNow('2026-05-06 00:05:00');
        
        Setting::create(['key' => 'grace_period_days', 'value' => '5', 'description' => 'grace period']);

        // A period for April 2026. Next month is May. Grace period ends on May 5th.
        // Today is May 6th, so this period should be locked.
        $periodApril = SubmissionPeriod::factory()->create([
            'period_month' => 4,
            'period_year' => 2026,
            'is_open' => true,
        ]);

        // A period for May 2026. This period is the current month. Should remain open.
        $periodMay = SubmissionPeriod::factory()->create([
            'period_month' => 5,
            'period_year' => 2026,
            'is_open' => true,
        ]);

        // A period for March 2026. Grace period ended long ago. Should be locked.
        $periodMarch = SubmissionPeriod::factory()->create([
            'period_month' => 3,
            'period_year' => 2026,
            'is_open' => true,
        ]);

        // A period for December 2025. Past year. Should be locked.
        $periodDec = SubmissionPeriod::factory()->create([
            'period_month' => 12,
            'period_year' => 2025,
            'is_open' => true,
        ]);

        // Act
        (new LockSubmissionPeriodsJob())->handle();

        // Assert
        $this->assertFalse($periodApril->fresh()->is_open);
        $this->assertNotNull($periodApril->fresh()->locked_at);

        $this->assertTrue($periodMay->fresh()->is_open);
        $this->assertNull($periodMay->fresh()->locked_at);

        $this->assertFalse($periodMarch->fresh()->is_open);
        $this->assertFalse($periodDec->fresh()->is_open);
    }

    public function test_it_does_not_lock_if_grace_period_has_not_passed()
    {
        // Arrange
        // Current date is mock to May 5th, 2026 (still within grace period)
        Carbon::setTestNow('2026-05-05 23:59:59');
        
        Setting::create(['key' => 'grace_period_days', 'value' => '5', 'description' => 'grace period']);

        // A period for April 2026. Should NOT be locked yet.
        $periodApril = SubmissionPeriod::factory()->create([
            'period_month' => 4,
            'period_year' => 2026,
            'is_open' => true,
        ]);

        // Act
        (new LockSubmissionPeriodsJob())->handle();

        // Assert
        $this->assertTrue($periodApril->fresh()->is_open);
    }
}
