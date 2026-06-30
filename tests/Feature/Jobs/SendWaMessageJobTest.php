<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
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

    private FonnteApiService $fonnte;

    private WaQuotaService $quotaService;

    private WaCircuitBreaker $breaker;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.fonnte.token' => 'test-token',
            'services.fonnte.url'   => 'https://api.fonnte.com/send',
        ]);
        $this->fonnte = app(FonnteApiService::class);
        $this->quotaService = app(WaQuotaService::class);
        $this->breaker = app(WaCircuitBreaker::class);
        Redis::flushdb();
    }

    public function test_job_updates_log_to_sent_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-001']], 200),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        (new SendWaMessageJob($log->id, '6281234567890', 'Test message'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'queued',
        ]);
        $this->assertNotNull($log->fresh()->sent_at);
    }

    public function test_job_stores_scalar_fonnte_message_id_without_truncating(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true, 'id' => '164877791'], 200),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        (new SendWaMessageJob($log->id, '6285190033890', 'Test message'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'                => $log->id,
            'status'            => 'queued',
            'fonnte_message_id' => '164877791',
        ]);
    }

    public function test_job_updates_log_to_failed_on_api_error(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'invalid token'], 400),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        $job = new SendWaMessageJob($log->id, '6281234567890', 'Test message');

        try {
            $job->handle($this->fonnte, $this->quotaService, $this->breaker);
            $this->fail('Expected RuntimeException was not thrown');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Fonnte error', $e->getMessage());
        }

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'failed',
        ]);
    }

    public function test_job_sends_correct_payload_to_fonnte(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-002']], 200),
        ]);
        config(['services.fonnte.token' => 'secret-token', 'services.fonnte.url' => 'https://api.fonnte.com/send']);

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        (new SendWaMessageJob($log->id, '6281234567890', 'Hello unit!'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->header('Authorization')[0] === 'secret-token'
                && $request['target'] === '6281234567890'
                && $request['message'] === 'Hello unit!';
        });
    }

    public function test_job_does_nothing_when_log_not_found(): void
    {
        Http::fake();

        $job = new SendWaMessageJob(99999, '6281234567890', 'Test');
        $job->handle($this->fonnte, $this->quotaService, $this->breaker);

        Http::assertNothingSent();
    }

    public function test_job_increments_quota_after_hitting_fonnte_api(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-003']], 200)]);

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertEquals(1, $this->quotaService->used());
    }

    public function test_job_does_not_increment_quota_on_fonnte_failure(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'error'], 400)]);

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        try {
            (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);
        } catch (\RuntimeException) {
        }

        $this->assertEquals(0, $this->quotaService->used());
    }

    public function test_job_sets_cooldown_after_successful_send(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-004']], 200)]);

        $phone = '6281234567890';

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, $phone, 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertTrue((bool) Redis::exists("wa_cooldown:{$phone}"));
    }

    public function test_job_does_not_increment_quota_for_test_send(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-005']], 200)]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertEquals(0, $this->quotaService->used());
    }

    public function test_job_sets_cooldown_for_test_send_to_protect_sender_number(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-006']], 200)]);

        $phone = '6281234567890';

        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);
        (new SendWaMessageJob($log->id, $phone, 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertTrue((bool) Redis::exists("wa_cooldown:{$phone}"));
    }

    public function test_job_increments_daily_quota_on_successful_send(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-007']], 200)]);

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertEquals(1, $this->quotaService->usedToday());
    }

    public function test_job_does_not_increment_daily_quota_for_test_send(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-008']], 200)]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertEquals(0, $this->quotaService->usedToday());
    }

    public function test_job_marks_log_as_held_when_circuit_breaker_is_open(): void
    {
        Http::fake();
        Redis::set('wa:breaker:state', 'open');

        $log = WaSendLog::factory()->create(['status' => 'pending']);
        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);

        Http::assertNothingSent();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'held']);
        $this->assertEquals(1, (int) Redis::get('wa:breaker:held_count'));
    }

    public function test_job_can_bypass_open_circuit_for_priority_messages(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['msg-priority']], 200)]);
        Redis::set('wa:breaker:state', 'open');

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        (new SendWaMessageJob($log->id, '6281234567890', 'priority', allowWhenCircuitOpen: true))
            ->handle($this->fonnte, $this->quotaService, $this->breaker);

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'queued',
            'fonnte_message_id' => 'msg-priority',
        ]);
    }

    public function test_failed_method_marks_log_as_failed_when_all_retries_exhausted(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'sending']);

        $job = new SendWaMessageJob($log->id, '6281234567890', 'test');
        $job->failed(new \RuntimeException('Permanent failure after retries'));

        $this->assertDatabaseHas('wa_send_logs', [
            'id'            => $log->id,
            'status'        => 'failed',
            'error_message' => 'max_retries_exceeded: Permanent failure after retries',
        ]);
    }

    public function test_connection_error_records_breaker_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        try {
            (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService, $this->breaker);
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
