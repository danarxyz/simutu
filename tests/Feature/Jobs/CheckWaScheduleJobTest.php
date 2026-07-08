<?php

namespace Tests\Feature\Jobs;

use App\Enums\WaEventType;
use App\Jobs\CheckWaScheduleJob;
use App\Jobs\SendWaMessageJob;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class CheckWaScheduleJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.fonnte.token' => 'test-token']);
        Redis::flushdb();
    }

    public function test_dispatches_for_unit_when_today_matches_offset(): void
    {
        // grace=5, period April 2026
        // deadline = Carbon::create(2026, 4, 1)->addMonth()->addDays(5-1)->startOfDay() = 5 May 2026
        // rule offset=-3 → target_date = deadline + (-3) = 2 May 2026
        // today = 2 May 2026 → should dispatch
        Carbon::setTestNow('2026-05-02');

        Queue::fake();

        Setting::create(['key' => 'grace_period_days', 'value' => '5']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()
            ->withTiming(-3)
            ->create(['wa_template_id' => $template->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => true,
        ]);

        (new CheckWaScheduleJob())->handle(app(\App\Services\WaNotificationService::class));

        Queue::assertPushed(SendWaMessageJob::class);

        Carbon::setTestNow();
    }

    public function test_only_dispatches_the_rule_whose_timing_matches_today(): void
    {
        Carbon::setTestNow('2026-05-02');

        Queue::fake();

        Setting::create(['key' => 'grace_period_days', 'value' => '5']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        $matchingTemplate = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()
            ->withTiming(-3)
            ->create(['wa_template_id' => $matchingTemplate->id]);

        $nonMatchingTemplate = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()
            ->withTiming(-2)
            ->create(['wa_template_id' => $nonMatchingTemplate->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => true,
        ]);

        (new CheckWaScheduleJob())->handle(app(\App\Services\WaNotificationService::class));

        Queue::assertPushed(SendWaMessageJob::class, 1);
        $this->assertDatabaseCount('wa_send_logs', 1);

        Carbon::setTestNow();
    }

    public function test_does_not_resend_same_reminder_when_redis_idempotency_is_lost(): void
    {
        Carbon::setTestNow('2026-05-02');

        Queue::fake();

        Setting::create(['key' => 'grace_period_days', 'value' => '5']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()
            ->withTiming(-3)
            ->create(['wa_template_id' => $template->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => true,
        ]);

        $job = new CheckWaScheduleJob();
        $job->handle(app(\App\Services\WaNotificationService::class));

        Redis::flushdb();

        $job->handle(app(\App\Services\WaNotificationService::class));

        Queue::assertPushed(SendWaMessageJob::class, 1);
        $this->assertDatabaseHas('wa_send_logs', [
            'status' => 'skipped',
            'error_message' => 'Idempotency: notifikasi terjadwal sudah memiliki log aktif untuk rule, unit, penerima, dan periode ini.',
        ]);

        Carbon::setTestNow();
    }

    public function test_does_not_dispatch_when_today_does_not_match_offset(): void
    {
        // same setup but today is 1 May 2026 (target is 2 May 2026) → no dispatch
        Carbon::setTestNow('2026-05-01');

        Queue::fake();

        Setting::create(['key' => 'grace_period_days', 'value' => '5']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()
            ->withTiming(-3)
            ->create(['wa_template_id' => $template->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => true,
        ]);

        (new CheckWaScheduleJob())->handle(app(\App\Services\WaNotificationService::class));

        Queue::assertNothingPushed();

        Carbon::setTestNow();
    }

    public function test_does_not_dispatch_for_locked_periods(): void
    {
        Carbon::setTestNow('2026-05-02');

        Queue::fake();

        Setting::create(['key' => 'grace_period_days', 'value' => '5']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()
            ->withTiming(-3)
            ->create(['wa_template_id' => $template->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => false, // locked
        ]);

        (new CheckWaScheduleJob())->handle(app(\App\Services\WaNotificationService::class));

        Queue::assertNothingPushed();

        Carbon::setTestNow();
    }
}
