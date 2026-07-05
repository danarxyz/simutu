<?php

namespace Tests\Feature\Services;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use App\Services\WaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaNotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        // Cegah panggilan HTTP nyata ke Fonnte (getDeviceProfile, validateNumbers)
        // yang membuat test flaky tergantung jaringan.
        Http::preventStrayRequests();
        Http::fake();
        $this->service = app(WaNotificationService::class);
    }

    protected function tearDown(): void
    {
        Redis::flushdb();
        parent::tearDown();
    }

    public function test_dispatch_skips_when_fonnte_token_empty(): void
    {
        config(['services.fonnte.token' => null]);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_skips_inactive_rules(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->inactive()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_renders_template_variables(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['name' => 'Budi', 'phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['name' => 'IGD', 'pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'body' => 'Halo {{unit_name}}, PIC: {{pic_name}}.',
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, [
            'unit_name' => 'IGD',
            'pic_name'  => 'Budi',
        ]);

        Queue::assertPushed(SendWaMessageJob::class, function ($job) {
            return str_contains($job->message, 'IGD') && str_contains($job->message, 'Budi');
        });
    }

    public function test_dispatch_skips_idempotent_send_same_rule_unit_today(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        $phone = '6281234567890';
        $idempotencyKey = "wa_sent:{$rule->id}:{$unit->id}:{$phone}:" . now()->format('Y-m-d');
        Redis::setex($idempotencyKey, 86400, '1');

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        Redis::del($idempotencyKey);
    }

    public function test_dispatch_does_not_skip_a_different_period_for_the_same_rule_unit_and_recipient_within_the_same_month(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::RevisionRequestSubmitted)->create(['body' => 'test']);
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        Queue::fake();

        // Two genuinely different periods requested by the same unit within the
        // same calendar month must both be dispatched, not silently deduped.
        $this->service->dispatchForUnit($rule->template->event_type, $unit, ['month_year' => 'Maret 2026']);
        $this->service->dispatchForUnit($rule->template->event_type, $unit, ['month_year' => 'April 2026']);

        Queue::assertPushed(SendWaMessageJob::class, 2);
        $this->assertDatabaseCount('wa_send_logs', 2);
        $this->assertDatabaseHas('wa_send_logs', ['period_key' => 'maret-2026:'.$unit->id]);
        $this->assertDatabaseHas('wa_send_logs', ['period_key' => 'april-2026:'.$unit->id]);
    }

    public function test_dispatch_skips_recipient_without_phone(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => null]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id'       => $unit->id,
            'status'        => 'failed',
            'error_message' => 'no_phone_number',
        ]);
    }

    public function test_dispatch_skips_unit_without_pic(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $unit = Unit::factory()->create(['pic_user_id' => null]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id'       => $unit->id,
            'status'        => 'failed',
            'error_message' => 'no_pic',
        ]);
    }

    public function test_dispatch_direct_sends_to_recipient(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Queue::fake();

        $log = $this->service->dispatchDirect(
            phone: '081234567890',
            message: 'Test direct message',
            unitId: null,
            triggerLabel: 'test_trigger',
        );

        $this->assertNotNull($log);
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status'          => 'pending',
            'forced_send'     => false,
        ]);
        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_direct_stores_forced_send_flag(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'test', force: true);

        $this->assertDatabaseHas('wa_send_logs', ['forced_send' => true]);
    }

    public function test_dispatch_direct_skips_opted_out_user_without_force(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);

        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'manual_test');

        $this->assertNull($log);
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'skipped',
            'error_message' => 'wa_opt_out',
            'trigger_label' => 'manual_test',
        ]);
    }

    public function test_dispatch_direct_skips_unconfirmed_user_without_force(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        User::factory()->create(['phone_number' => '081234567890', 'wa_confirmed_at' => null]);

        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'manual_test');

        $this->assertNull($log);
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'skipped',
            'error_message' => 'wa_not_confirmed',
        ]);
    }

    public function test_dispatch_direct_skips_recipient_on_cooldown(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Redis::setex('wa_cooldown:6281234567890', 3600, '1');

        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'manual_test');

        $this->assertNull($log);
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'skipped',
            'error_message' => 'cooldown_active',
        ]);
    }

    public function test_dispatch_skips_unconfirmed_recipient(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_confirmed_at' => null]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'skipped',
            'error_message' => 'wa_not_confirmed',
        ]);
    }

    public function test_dispatch_skips_recipient_when_daily_user_cap_reached(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Setting::updateOrCreate(['key' => 'wa_daily_user_cap'], ['value' => '1', 'description' => 'Daily user cap']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);
        Redis::incr(app(\App\Services\WaQuotaService::class)->recipientDailyRedisKey('6281234567890'));

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'skipped',
            'error_message' => 'recipient_daily_quota_exceeded',
        ]);
    }

    public function test_dispatch_skips_opted_out_user(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('wa_send_logs', 0);
    }

    public function test_dispatch_skips_tier2_when_daily_quota_reached(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Setting::updateOrCreate(['key' => 'wa_daily_cap'], ['value' => '1', 'description' => 'Daily cap']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);
        Redis::incr(app(\App\Services\WaQuotaService::class)->dailyRedisKey());

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'skipped',
            'error_message' => 'daily_quota_exceeded',
        ]);
    }

    public function test_dispatch_only_incomplete_skips_complete_unit(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
            'conditions'     => ['only_incomplete' => true],
        ]);

        $this->mock(\App\Services\LaporanService::class, function ($mock) {
            $mock->shouldReceive('getIncompleteDaysCount')->andReturn(0);
        });

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_only_incomplete_sends_when_unit_has_missing_days(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
            'conditions'     => ['only_incomplete' => true],
        ]);

        $this->mock(\App\Services\LaporanService::class, function ($mock) {
            $mock->shouldReceive('getIncompleteDaysCount')->andReturn(3);
        });

        Queue::fake();

        app(WaNotificationService::class)->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_skips_tier2_when_circuit_breaker_open(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        Redis::set('wa:breaker:state', 'open');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNothingPushed();

        Redis::del('wa:breaker:state');
    }

    public function test_dispatch_sends_tier1_even_when_circuit_breaker_open(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        Redis::set('wa:breaker:state', 'open');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::SubmissionLocked)->create(['body' => 'test']);
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::SubmissionLocked, $unit, []);

        Queue::assertPushed(SendWaMessageJob::class);

        Redis::del('wa:breaker:state');
    }

    public function test_idempotency_key_prevents_duplicate_dispatch_same_day(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $rule = WaNotificationRule::factory()->create([
            'wa_template_id' => WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create(['body' => 'test'])->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        $phone = '6281234567890';
        Redis::setex("wa_sent:{$rule->id}:{$unit->id}:{$phone}:" . now()->format('Y-m-d'), 86400, '1');

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNothingPushed();

        Redis::del("wa_sent:{$rule->id}:{$unit->id}:{$phone}:" . now()->format('Y-m-d'));
    }
}
