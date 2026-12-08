<?php

namespace Tests\Feature\Services;

use App\Enums\WaEventType;
use App\Jobs\SendPushNotificationJob;
use App\Jobs\SendWaMessageJob;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use App\Services\LaporanService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaFailureGuidanceService;
use App\Services\WaNotificationService;
use App\Services\WaQuotaService;
use Carbon\Carbon;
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
        // Cegah panggilan HTTP nyata ke layanan WhatsApp yang membuat test
        // flaky tergantung jaringan.
        Http::preventStrayRequests();
        Http::fake();
        $this->service = app(WaNotificationService::class);
    }

    protected function tearDown(): void
    {
        Redis::flushdb();
        parent::tearDown();
    }

    public function test_dispatch_skips_when_provider_credentials_empty(): void
    {
        config(['services.kaiwa.api_key' => null, 'services.kaiwa.device_id' => null]);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_skips_inactive_rules(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->inactive()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_renders_template_variables(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['name' => 'Budi', 'phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['name' => 'IGD', 'pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'body' => 'Halo {{unit_name}}, PIC: {{pic_name}}.',
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, [
            'unit_name' => 'IGD',
            'pic_name' => 'Budi',
        ]);

        Queue::assertPushed(SendWaMessageJob::class, function ($job) {
            return str_contains($job->message, 'IGD') && str_contains($job->message, 'Budi');
        });
    }

    public function test_dispatch_skips_idempotent_send_same_rule_unit_today(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        $phone = '6281234567890';
        $idempotencyKey = "wa_sent:{$rule->id}:{$unit->id}:{$phone}:".now()->format('Y-m-d');
        Redis::setex($idempotencyKey, 86400, '1');

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);

        Redis::del($idempotencyKey);
    }

    public function test_dispatch_does_not_skip_a_different_period_for_the_same_rule_unit_and_recipient_within_the_same_month(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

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

    public function test_validation_requested_uses_validation_period_key_and_triggering_user(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $submitter = User::factory()->create();
        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ValidationRequested)->create(['body' => 'test {{month_year}}']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(
            WaEventType::ValidationRequested,
            $unit,
            ['month_year' => 'Juni 2026'],
            triggeredByUserId: $submitter->id,
        );

        Queue::assertPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'triggered_by_user_id' => $submitter->id,
            'trigger_label' => WaEventType::ValidationRequested->value,
            'period_key' => 'juni-2026:'.$unit->id,
            'status' => 'pending',
        ]);
    }

    public function test_dispatch_skips_recipient_without_phone(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => null]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'failed',
            'error_message' => 'no_phone_number',
        ]);
    }

    public function test_dispatch_skips_unit_without_pic(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $unit = Unit::factory()->create(['pic_user_id' => null]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'failed',
            'error_message' => 'no_pic',
        ]);
    }

    public function test_dispatch_direct_sends_to_recipient(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Queue::fake();

        $log = $this->service->dispatchDirect(
            phone: '081234567890',
            message: 'Test direct message',
            unitId: null,
            triggerLabel: 'test_trigger',
        );

        $this->assertNotNull($log);
        $this->assertNotNull($log->scheduled_at);
        $this->assertTrue($log->scheduled_at->isFuture());
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'pending',
            'forced_send' => false,
        ]);
        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_direct_stores_forced_send_flag(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'test', force: true);

        $this->assertDatabaseHas('wa_send_logs', ['forced_send' => true]);
    }

    public function test_dispatch_direct_skips_opted_out_user_without_force(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);

        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'manual_test');

        $this->assertNotNull($log);
        $this->assertSame('skipped', $log->status);
        $this->assertSame('wa_opt_out', $log->error_message);
        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'skipped',
            'error_message' => 'wa_opt_out',
            'trigger_label' => 'manual_test',
        ]);
    }

    public function test_dispatch_direct_skips_unconfirmed_user_without_force(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        User::factory()->create(['phone_number' => '081234567890', 'wa_confirmed_at' => null]);

        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'manual_test');

        $this->assertNotNull($log);
        $this->assertSame('skipped', $log->status);
        $this->assertSame('wa_not_confirmed', $log->error_message);
        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'skipped',
            'error_message' => 'wa_not_confirmed',
        ]);
    }

    public function test_dispatch_direct_skips_recipient_on_cooldown(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Redis::setex('wa_cooldown:6281234567890', 3600, '1');

        Queue::fake();

        $log = $this->service->dispatchDirect('081234567890', 'msg', null, 'manual_test');

        $this->assertNotNull($log);
        $this->assertSame('skipped', $log->status);
        $this->assertSame('cooldown_active', $log->error_message);
        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'recipient_phone' => '6281234567890',
            'status' => 'skipped',
            'error_message' => 'cooldown_active',
        ]);
    }

    public function test_dispatch_skips_unconfirmed_recipient(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_confirmed_at' => null]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'skipped',
            'error_message' => 'wa_not_confirmed',
        ]);
    }

    public function test_dispatch_skips_recipient_when_daily_user_cap_reached(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Setting::updateOrCreate(['key' => 'wa_daily_user_cap'], ['value' => '1', 'description' => 'Daily user cap']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);
        Redis::incr(app(WaQuotaService::class)->recipientDailyRedisKey('6281234567890'));

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'skipped',
            'error_message' => 'recipient_daily_quota_exceeded',
        ]);
    }

    public function test_dispatch_skips_opted_out_user(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseCount('wa_send_logs', 0);
    }

    public function test_dispatch_skips_tier2_when_daily_quota_reached(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Setting::updateOrCreate(['key' => 'wa_daily_cap'], ['value' => '1', 'description' => 'Daily cap']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);
        Redis::incr(app(WaQuotaService::class)->dailyRedisKey());

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'skipped',
            'error_message' => 'daily_quota_exceeded',
        ]);
    }

    public function test_will_deliver_immediately_false_when_token_missing(): void
    {
        config(['services.kaiwa.api_key' => null, 'services.kaiwa.device_id' => null]);
        Setting::query()->whereIn('key', ['kaiwa_api_key', 'kaiwa_device_id'])->delete();

        $this->assertFalse($this->service->willDeliverImmediately(WaEventType::ValidationRequested));
    }

    public function test_will_deliver_immediately_false_when_circuit_open_for_tier2_event(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        app(WaCircuitBreaker::class)->open('poll:device_connection_failed');

        $this->assertFalse($this->service->willDeliverImmediately(WaEventType::ValidationRequested));
    }

    public function test_will_deliver_immediately_true_for_tier1_event_even_when_circuit_open(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        app(WaCircuitBreaker::class)->open('poll:device_connection_failed');

        $this->assertTrue($this->service->willDeliverImmediately(WaEventType::SubmissionLocked));
    }

    public function test_will_deliver_immediately_true_when_healthy(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $this->assertTrue($this->service->willDeliverImmediately(WaEventType::ValidationRequested));
    }

    public function test_dispatch_holds_tier2_message_when_circuit_open(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        app(WaCircuitBreaker::class)->open('poll:device_connection_failed');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'recipient_phone' => '6281234567890',
            'status' => 'held',
        ]);
        $this->assertSame(1, app(WaCircuitBreaker::class)->heldCount());
    }

    public function test_dispatch_held_message_has_period_key_for_correlation(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        app(WaCircuitBreaker::class)->open('poll:device_connection_failed');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ValidationRequested)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ValidationRequested, $unit, ['month_year' => 'Juni 2026']);

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'status' => 'held',
            'period_key' => 'juni-2026:'.$unit->id,
        ]);
    }

    public function test_dispatch_only_incomplete_skips_complete_unit(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
            'conditions' => ['only_incomplete' => true],
        ]);

        $this->mock(LaporanService::class, function ($mock) {
            $mock->shouldReceive('getIncompleteDaysCount')->andReturn(0);
        });

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_only_incomplete_sends_when_unit_has_missing_days(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
            'conditions' => ['only_incomplete' => true],
        ]);

        $this->mock(LaporanService::class, function ($mock) {
            $mock->shouldReceive('getIncompleteDaysCount')->andReturn(3);
        });

        Queue::fake();

        app(WaNotificationService::class)->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_skips_tier2_when_circuit_breaker_open(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        Redis::set('wa:breaker:state', 'open');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);

        Redis::del('wa:breaker:state');
    }

    public function test_dispatch_sends_tier1_even_when_circuit_breaker_open(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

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
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $rule = WaNotificationRule::factory()->create([
            'wa_template_id' => WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create(['body' => 'test'])->id,
            'recipients' => ['type' => 'pic'],
        ]);

        $phone = '6281234567890';
        Redis::setex("wa_sent:{$rule->id}:{$unit->id}:{$phone}:".now()->format('Y-m-d'), 86400, '1');

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);

        Redis::del("wa_sent:{$rule->id}:{$unit->id}:{$phone}:".now()->format('Y-m-d'));
    }

    public function test_dispatch_for_unit_returns_created_logs_for_mixed_batch(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $sentTo = User::factory()->create(['phone_number' => '081111111111']);
        $skippedUser = User::factory()->create(['phone_number' => '082222222222', 'wa_confirmed_at' => null]);
        $unit = Unit::factory()->create();
        $unit->users()->attach([$sentTo->id, $skippedUser->id]);

        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'all_unit_users'],
        ]);

        Queue::fake();

        $logs = $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        $this->assertCount(2, $logs);
        $statuses = collect($logs)->pluck('status')->sort()->values()->all();
        $this->assertSame(['pending', 'skipped'], $statuses);
    }

    public function test_describe_outcome_for_null_log(): void
    {
        $outcome = $this->service->describeOutcome(null);

        $this->assertSame('danger', $outcome['color']);
        $this->assertStringContainsString('token belum diatur', $outcome['title']);
    }

    public function test_describe_outcome_for_pending_log(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'pending', 'recipient_name' => 'Budi']);

        $outcome = $this->service->describeOutcome($log);

        $this->assertSame('success', $outcome['color']);
        $this->assertStringContainsString('Budi', $outcome['title']);
    }

    public function test_describe_outcome_for_pending_log_shows_eta_in_seconds(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'pending',
            'recipient_name' => 'Budi',
            'scheduled_at' => now()->addSeconds(45),
        ]);

        $outcome = $this->service->describeOutcome($log);

        $this->assertMatchesRegularExpression('/dalam ~4[0-5] detik/', $outcome['title']);
    }

    public function test_describe_outcome_for_pending_log_shows_eta_in_minutes(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'pending',
            'recipient_name' => 'Budi',
            'scheduled_at' => now()->addMinutes(3),
        ]);

        $outcome = $this->service->describeOutcome($log);

        $this->assertStringContainsString('dalam ~3 menit', $outcome['title']);
    }

    public function test_describe_outcome_for_skipped_log_uses_failure_guidance(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'skipped',
            'error_message' => 'recipient_daily_quota_exceeded',
        ]);

        $outcome = $this->service->describeOutcome($log);

        $this->assertStringStartsWith('Batas pengiriman harian tercapai.', $outcome['title']);
        $this->assertStringContainsString('Coba lagi dalam', $outcome['title']);
    }

    public function test_describe_batch_outcome_for_empty_logs(): void
    {
        $outcome = $this->service->describeBatchOutcome([]);

        $this->assertSame('warning', $outcome['color']);
    }

    public function test_describe_batch_outcome_reports_mixed_results(): void
    {
        $logs = [
            WaSendLog::factory()->create(['status' => 'pending']),
            WaSendLog::factory()->create(['status' => 'skipped', 'error_message' => 'recipient_daily_quota_exceeded']),
        ];

        $outcome = $this->service->describeBatchOutcome($logs);

        $this->assertSame('warning', $outcome['color']);
        $this->assertStringContainsString('1 penerima diantrikan', $outcome['title']);
        $this->assertStringContainsString('1 penerima dilewati (Batas pengiriman harian tercapai.', $outcome['title']);
    }

    public function test_describe_batch_outcome_shows_eta_for_last_queued_recipient(): void
    {
        $logs = [
            WaSendLog::factory()->create(['status' => 'pending', 'scheduled_at' => now()->addSeconds(30)]),
            WaSendLog::factory()->create(['status' => 'pending', 'scheduled_at' => now()->addMinutes(5)]),
        ];

        $outcome = $this->service->describeBatchOutcome($logs);

        $this->assertStringContainsString('2 penerima diantrikan (selesai dalam ~5 menit)', $outcome['title']);
    }

    public function test_push_mirror_is_sent_alongside_whatsapp(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_confirmed_at' => now()]);
        $unit = Unit::factory()->create(['name' => 'IGD', 'pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, [
            'unit_name' => 'IGD',
            'month_year' => 'April 2026',
            'deadline' => '05 Mei 2026',
        ]);

        Queue::assertPushed(SendWaMessageJob::class);
        Queue::assertPushed(SendPushNotificationJob::class, function ($job) use ($pic) {
            return $job->userIds === [$pic->id]
                && str_contains($job->payload['body'], 'IGD')
                && str_contains($job->payload['body'], 'April 2026')
                && ! str_contains($job->payload['body'], '{{');
        });
    }

    public function test_push_mirror_still_sent_when_whatsapp_is_not_configured(): void
    {
        config(['services.kaiwa.api_key' => null, 'services.kaiwa.device_id' => null]);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        Queue::assertPushed(SendPushNotificationJob::class);
    }

    public function test_push_mirror_ignores_whatsapp_opt_out(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
        Queue::assertPushed(SendPushNotificationJob::class, fn ($job) => $job->userIds === [$pic->id]);
    }

    public function test_push_mirror_respects_only_incomplete_condition(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
            'conditions' => ['only_incomplete' => true],
        ]);

        $this->mock(LaporanService::class, function ($mock) {
            $mock->shouldReceive('getIncompleteDaysCount')->andReturn(0);
        });

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_push_mirror_can_be_switched_off(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Setting::updateOrCreate(['key' => 'push_mirror_wa'], ['value' => '0', 'description' => 'test']);

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_confirmed_at' => now()]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertPushed(SendWaMessageJob::class);
        Queue::assertNotPushed(SendPushNotificationJob::class);
    }

    public function test_push_mirror_sends_once_per_event_per_unit_per_day(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);
        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertPushed(SendPushNotificationJob::class, 1);
    }

    /**
     * Template yang dimatikan admin berarti event ini sengaja dibungkam. Kalau cermin
     * push berjalan lebih dulu, admin mematikan template lalu tetap melihat pesannya
     * keluar di ponsel, tanpa tahu dari mana.
     */
    public function test_push_mirror_is_silent_when_template_is_inactive(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'body' => 'test',
            'is_active' => false,
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_push_mirror_to_roles_is_silent_when_template_is_inactive(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $manager = User::factory()->create(['phone_number' => '081234567890']);
        $manager->assignRole('manajemen');
        WaTemplate::factory()->forEvent(WaEventType::LaporanRsTerbit)->create([
            'body' => 'test',
            'is_active' => false,
        ]);

        Queue::fake();

        $this->service->dispatchToRoles(WaEventType::LaporanRsTerbit, ['manajemen'], [
            'layer_label' => 'INM',
            'periode' => 'September 2026',
        ]);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_to_roles_mengklaim_idempotensi_sebelum_membuat_log_dan_job(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $manager = User::factory()->create([
            'phone_number' => '081234567890',
            'wa_confirmed_at' => now(),
        ]);
        $manager->assignRole('manajemen');
        WaTemplate::factory()->forEvent(WaEventType::LaporanRsTerbit)->create([
            'body' => 'Laporan {{layer_label}} periode {{periode}} terbit.',
        ]);

        Queue::fake();
        $context = ['layer_label' => 'INM', 'periode' => 'September 2026'];

        $this->service->dispatchToRoles(WaEventType::LaporanRsTerbit, ['manajemen'], $context);
        $this->service->dispatchToRoles(WaEventType::LaporanRsTerbit, ['manajemen'], $context);

        Queue::assertPushed(SendWaMessageJob::class, 1);
        $this->assertDatabaseCount('wa_send_logs', 1);
    }

    public function test_dispatch_to_roles_melepas_reservasi_bila_broker_gagal_agar_retry_tidak_tertahan(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $manager = User::factory()->create([
            'phone_number' => '081234567890',
            'wa_confirmed_at' => now(),
        ]);
        $manager->assignRole('manajemen');
        WaTemplate::factory()->forEvent(WaEventType::LaporanRsTerbit)->create([
            'body' => 'Laporan {{periode}} terbit.',
        ]);

        Queue::fake();
        $service = new class(app(LaporanService::class), app(WaQuotaService::class), app(WaCircuitBreaker::class), app(WaFailureGuidanceService::class)) extends WaNotificationService
        {
            private int $dispatchAttempts = 0;

            protected function dispatchWaJob(
                WaSendLog $log,
                string $phone,
                string $message,
                bool $allowWhenCircuitOpen,
                ?Carbon $delay = null,
            ): void {
                $this->dispatchAttempts++;

                if ($this->dispatchAttempts === 1) {
                    throw new \RuntimeException('queue unavailable');
                }

                parent::dispatchWaJob($log, $phone, $message, $allowWhenCircuitOpen, $delay);
            }
        };

        $context = ['periode' => 'September 2026'];
        $key = 'wa_sent:'.WaEventType::LaporanRsTerbit->value.':6281234567890:September 2026';

        try {
            $service->dispatchToRoles(WaEventType::LaporanRsTerbit, ['manajemen'], $context);
            $this->fail('Dispatch pertama seharusnya gagal.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('queue unavailable', $exception->getMessage());
        }

        $this->assertFalse((bool) Redis::exists($key));
        $this->assertDatabaseHas('wa_send_logs', [
            'status' => 'failed',
            'error_message' => 'queue_dispatch_failed',
        ]);

        $created = $service->dispatchToRoles(WaEventType::LaporanRsTerbit, ['manajemen'], $context);

        $this->assertCount(1, $created);
        Queue::assertPushed(SendWaMessageJob::class, 1);
    }

    public function test_reservasi_tetap_terkunci_bila_pencatatan_dispatch_gagal_tidak_dapat_disimpan(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $manager = User::factory()->create([
            'phone_number' => '081234567890',
            'wa_confirmed_at' => now(),
        ]);
        $manager->assignRole('manajemen');
        WaTemplate::factory()->forEvent(WaEventType::LaporanRsTerbit)->create([
            'body' => 'Laporan {{periode}} terbit.',
        ]);

        Queue::fake();
        $service = new class(app(LaporanService::class), app(WaQuotaService::class), app(WaCircuitBreaker::class), app(WaFailureGuidanceService::class)) extends WaNotificationService
        {
            protected function dispatchWaJob(
                WaSendLog $log,
                string $phone,
                string $message,
                bool $allowWhenCircuitOpen,
                ?Carbon $delay = null,
            ): void {
                throw new \RuntimeException('queue unavailable');
            }
        };

        WaSendLog::updating(function (WaSendLog $log): void {
            if ($log->error_message === 'queue_dispatch_failed') {
                throw new \RuntimeException('database update failed');
            }
        });

        $context = ['periode' => 'September 2026'];
        $key = 'wa_sent:'.WaEventType::LaporanRsTerbit->value.':6281234567890:September 2026';

        try {
            $service->dispatchToRoles(WaEventType::LaporanRsTerbit, ['manajemen'], $context);
            $this->fail('Dispatch seharusnya gagal tertutup.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('database update failed', $exception->getMessage());
        }

        $this->assertTrue((bool) Redis::exists($key));
        $this->assertDatabaseHas('wa_send_logs', ['status' => 'pending']);
        Queue::assertNotPushed(SendWaMessageJob::class);
    }

    public function test_dispatch_rule_melepas_reservasi_bila_broker_gagal_agar_retry_tidak_tertahan(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create([
            'phone_number' => '081234567890',
            'wa_confirmed_at' => now(),
        ]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create(['body' => 'Pengingat']);
        $rule = WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();
        $service = new class(app(LaporanService::class), app(WaQuotaService::class), app(WaCircuitBreaker::class), app(WaFailureGuidanceService::class)) extends WaNotificationService
        {
            private int $dispatchAttempts = 0;

            protected function dispatchWaJob(
                WaSendLog $log,
                string $phone,
                string $message,
                bool $allowWhenCircuitOpen,
                ?Carbon $delay = null,
            ): void {
                $this->dispatchAttempts++;

                if ($this->dispatchAttempts === 1) {
                    throw new \RuntimeException('queue unavailable');
                }

                parent::dispatchWaJob($log, $phone, $message, $allowWhenCircuitOpen, $delay);
            }
        };

        $key = "wa_sent:{$rule->id}:{$unit->id}:6281234567890:".now()->format('Y-m-d');

        try {
            $service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);
            $this->fail('Dispatch pertama seharusnya gagal.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('queue unavailable', $exception->getMessage());
        }

        $this->assertFalse((bool) Redis::exists($key));
        $this->assertDatabaseHas('wa_send_logs', [
            'status' => 'failed',
            'error_message' => 'queue_dispatch_failed',
        ]);

        $created = $service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        $this->assertCount(1, $created);
        Queue::assertPushed(SendWaMessageJob::class, 1);
    }

    /**
     * Dedup harian tidak boleh menelan kejadian untuk periode laporan yang berbeda:
     * satu unit bisa mengajukan validasi September dan Oktober di hari yang sama.
     */
    public function test_push_mirror_separates_different_report_periods_on_the_same_day(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ValidationRequested)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ValidationRequested, $unit, ['month_year' => 'September 2026']);
        $this->service->dispatchForUnit(WaEventType::ValidationRequested, $unit, ['month_year' => 'Oktober 2026']);
        $this->service->dispatchForUnit(WaEventType::ValidationRequested, $unit, ['month_year' => 'September 2026']);

        Queue::assertPushed(SendPushNotificationJob::class, 2);
    }
}
