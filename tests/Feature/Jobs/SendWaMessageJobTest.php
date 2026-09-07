<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use App\Services\KaiwaApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\WaQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class SendWaMessageJobTest extends TestCase
{
    use RefreshDatabase;

    private KaiwaApiService $wa;

    private WaQuotaService $quotaService;

    private WaCircuitBreaker $breaker;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
        $this->wa = app(KaiwaApiService::class);
        $this->quotaService = app(WaQuotaService::class);
        $this->breaker = app(WaCircuitBreaker::class);
        Redis::flushdb();
    }

    public function test_job_updates_log_to_sent_on_success(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-001', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        (new SendWaMessageJob($log->id, '6281234567890', 'Test message'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'queued',
        ]);
        $this->assertNotNull($log->fresh()->sent_at);
    }

    public function test_job_updates_log_to_failed_on_api_error(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response(['status' => 'error', 'message' => 'Invalid API key'], 401),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        $job = new SendWaMessageJob($log->id, '6281234567890', 'Test message');

        try {
            $job->handle($this->wa, $this->quotaService, $this->breaker);
            $this->fail('Expected RuntimeException was not thrown');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('WhatsApp API error', $e->getMessage());
        }

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'failed',
        ]);
    }

    public function test_job_sends_correct_payload_to_provider(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-002', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);
        config(['services.kaiwa.api_key' => 'secret-key']);

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        (new SendWaMessageJob($log->id, '6281234567890', 'Hello unit!'))->handle($this->wa, $this->quotaService, $this->breaker);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://kaiwa.test/api/v1/messages'
                && $request->header('X-API-Key')[0] === 'secret-key'
                && $request['to'] === '6281234567890'
                && $request['content']['text'] === 'Hello unit!';
        });
    }

    public function test_job_does_nothing_when_log_not_found(): void
    {
        Http::fake();

        $job = new SendWaMessageJob(99999, '6281234567890', 'Test');
        $job->handle($this->wa, $this->quotaService, $this->breaker);

        Http::assertNothingSent();
    }

    public function test_job_increments_quota_after_hitting_provider_api(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-003', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertEquals(1, $this->quotaService->used());
    }

    public function test_job_does_not_increment_quota_on_provider_failure(): void
    {
        Http::fake(['kaiwa.test/api/v1/*' => Http::response(['status' => 'error', 'message' => 'error'], 400)]);

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        try {
            (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);
        } catch (\RuntimeException) {
        }

        $this->assertEquals(0, $this->quotaService->used());
    }

    public function test_job_sets_cooldown_after_successful_send(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-004', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $phone = '6281234567890';

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, $phone, 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertTrue((bool) Redis::exists("wa_cooldown:{$phone}"));
    }

    public function test_job_does_not_increment_quota_for_test_send(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-005', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertEquals(0, $this->quotaService->used());
    }

    public function test_job_sets_cooldown_for_test_send_to_protect_sender_number(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-006', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $phone = '6281234567890';

        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);
        (new SendWaMessageJob($log->id, $phone, 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertTrue((bool) Redis::exists("wa_cooldown:{$phone}"));
    }

    public function test_job_increments_daily_quota_on_successful_send(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-007', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertEquals(1, $this->quotaService->usedToday());
    }

    public function test_job_does_not_increment_daily_quota_for_test_send(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-008', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertEquals(0, $this->quotaService->usedToday());
    }

    public function test_job_marks_log_as_held_when_circuit_breaker_is_open(): void
    {
        Http::fake();
        Redis::set('wa:breaker:state', 'open');

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);

        Http::assertNothingSent();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'held']);
        $this->assertEquals(1, (int) Redis::get('wa:breaker:held_count'));
    }

    public function test_job_can_bypass_open_circuit_for_priority_messages(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/*' => Http::response([
                'status' => 'success',
                'data' => ['message_id' => 'msg-priority', 'status' => 'queued', 'quota_remaining' => 900],
            ], 202),
        ]);
        Redis::set('wa:breaker:state', 'open');

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        (new SendWaMessageJob($log->id, '6281234567890', 'priority', allowWhenCircuitOpen: true))
            ->handle($this->wa, $this->quotaService, $this->breaker);

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'queued',
            'provider_message_id' => 'msg-priority',
        ]);
    }

    public function test_failed_method_marks_log_as_failed_when_all_retries_exhausted(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'sending']);

        $job = new SendWaMessageJob($log->id, '6281234567890', 'test');
        $job->failed(new \RuntimeException('Permanent failure after retries'));

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'failed',
            'error_message' => 'max_retries_exceeded: Permanent failure after retries',
        ]);
    }

    public function test_connection_error_records_breaker_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        try {
            (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->wa, $this->quotaService, $this->breaker);
            $this->fail('Expected ConnectionException was not thrown');
        } catch (ConnectionException) {
        }

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'failed',
        ]);
        $this->assertEquals(1, (int) Redis::get('wa:breaker:consecutive_failures'));
    }
}
