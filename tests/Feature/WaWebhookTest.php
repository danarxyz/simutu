<?php

namespace Tests\Feature;

use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-secret-abc123';

    private string $deviceId = '01HZDEVICE0000000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.kaiwa.webhook_secret' => $this->secret,
            'services.kaiwa.device_id' => $this->deviceId,
        ]);
    }

    private function statusPayload(string $event, array $data): array
    {
        return ['event' => $event, 'data' => $data];
    }

    public function test_status_webhook_updates_log_to_sent(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZMSG001',
        ]);

        $response = $this->postJson(
            "/webhook/wa/{$this->secret}/status",
            $this->statusPayload('message.sent', ['message_id' => '01HZMSG001', 'status' => 'sent'])
        );

        $response->assertOk();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_status_webhook_treats_delivered_as_sent(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZMSG002',
        ]);

        $this->postJson(
            "/webhook/wa/{$this->secret}/status",
            $this->statusPayload('message.delivered', ['message_id' => '01HZMSG002', 'status' => 'delivered'])
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_status_webhook_updates_log_to_failed_with_reason(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZMSG003',
        ]);

        $this->postJson(
            "/webhook/wa/{$this->secret}/status",
            $this->statusPayload('message.failed', ['message_id' => '01HZMSG003', 'status' => 'failed', 'error' => 'invalid'])
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'failed',
            'error_message' => 'invalid',
        ]);
    }

    public function test_status_webhook_infers_status_from_event_name(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZMSG004',
        ]);

        $this->postJson(
            "/webhook/wa/{$this->secret}/status",
            $this->statusPayload('message.sent', ['message_id' => '01HZMSG004'])
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_status_webhook_returns_403_for_wrong_secret(): void
    {
        $this->postJson(
            '/webhook/wa/wrong-secret/status',
            $this->statusPayload('message.sent', ['message_id' => '01HZMSG001'])
        )->assertForbidden();
    }

    public function test_device_webhook_sets_circuit_open_on_disconnect(): void
    {
        Redis::flushdb();

        $this->postJson("/webhook/wa/{$this->secret}/device", [
            'event' => 'device.disconnected',
            'data' => ['device_id' => $this->deviceId, 'reason' => 'logged out'],
        ])->assertOk();

        $this->assertEquals('open', Redis::get('wa:breaker:state'));
    }

    public function test_device_webhook_clears_circuit_on_connect(): void
    {
        Redis::flushdb();
        Redis::set('wa:breaker:state', 'open');

        $this->postJson("/webhook/wa/{$this->secret}/device", [
            'event' => 'device.connected',
            'data' => ['device_id' => $this->deviceId, 'phone_number' => '628123456789'],
        ])->assertOk();

        $this->assertEquals('closed', Redis::get('wa:breaker:state'));
    }

    public function test_status_webhook_ignores_unknown_status(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZMSG099',
        ]);

        $this->postJson(
            "/webhook/wa/{$this->secret}/status",
            $this->statusPayload('message.unknown', ['message_id' => '01HZMSG099', 'status' => 'unknown_status'])
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

    public function test_status_webhook_returns_ok_when_id_is_missing(): void
    {
        $this->postJson(
            "/webhook/wa/{$this->secret}/status",
            $this->statusPayload('message.sent', ['status' => 'sent'])
        )->assertOk();
    }

    public function test_status_webhook_rate_limits_excessive_requests(): void
    {
        config(['services.kaiwa.webhook_rate_limit' => 2]);

        $payload = $this->statusPayload('message.sent', ['message_id' => 'msg-rl-001', 'status' => 'sent']);

        $this->postJson("/webhook/wa/{$this->secret}/status", $payload)->assertOk();
        $this->postJson("/webhook/wa/{$this->secret}/status", $payload)->assertOk();
        $this->postJson("/webhook/wa/{$this->secret}/status", $payload)->assertStatus(429);
    }

    public function test_device_webhook_rate_limits_excessive_requests(): void
    {
        config(['services.kaiwa.webhook_rate_limit' => 2]);

        $payload = ['event' => 'device.connected', 'data' => ['device_id' => $this->deviceId]];

        $this->postJson("/webhook/wa/{$this->secret}/device", $payload)->assertOk();
        $this->postJson("/webhook/wa/{$this->secret}/device", $payload)->assertOk();
        $this->postJson("/webhook/wa/{$this->secret}/device", $payload)->assertStatus(429);
    }

    public function test_device_webhook_ignores_event_from_mismatched_device(): void
    {
        Redis::flushdb();
        Redis::set('wa:device:number', '628111');
        Redis::set('wa:breaker:state', 'closed');

        $this->postJson("/webhook/wa/{$this->secret}/device", [
            'event' => 'device.disconnected',
            'data' => ['device_id' => '01HZOTHER0000000000000000', 'phone_number' => '628999', 'reason' => 'logged out'],
        ])->assertOk();

        // Breaker tidak ikut terbuka oleh perangkat asing, nomor aktif tidak ketimpa.
        $this->assertNotSame('open', Redis::get('wa:breaker:state'));
        $this->assertSame('628111', Redis::get('wa:device:number'));
    }

    public function test_device_webhook_processes_matching_device(): void
    {
        Redis::flushdb();

        $this->postJson("/webhook/wa/{$this->secret}/device", [
            'event' => 'device.disconnected',
            'data' => ['device_id' => $this->deviceId, 'phone_number' => '628111', 'reason' => 'logged out'],
        ])->assertOk();

        $this->assertSame('open', Redis::get('wa:breaker:state'));
    }

    public function test_status_webhook_skips_duplicate_message_id(): void
    {
        Redis::flushdb();

        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => 'msg-dedup-001',
        ]);

        $payload = $this->statusPayload('message.sent', ['message_id' => 'msg-dedup-001', 'status' => 'sent']);

        // First call processes and updates status to sent
        $this->postJson("/webhook/wa/{$this->secret}/status", $payload)->assertOk();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);

        // Refresh first so Eloquent sees status='sent', then update to 'queued' marks it dirty
        $log->refresh();
        $log->update(['status' => 'queued']);

        // Second call with same message_id must be skipped (dedup)
        $this->postJson("/webhook/wa/{$this->secret}/status", $payload)->assertOk();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

    public function test_status_webhook_accepts_valid_signature(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZSIG001',
        ]);

        $payload = $this->statusPayload('message.sent', ['message_id' => '01HZSIG001', 'status' => 'sent']);
        $timestamp = (string) time();
        $body = json_encode($payload);
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $this->secret);

        $this->call(
            'POST',
            "/webhook/wa/{$this->secret}/status",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => "sha256={$signature}",
                'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
            ],
            $body,
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_status_webhook_rejects_tampered_signature(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZSIG002',
        ]);

        $payload = $this->statusPayload('message.failed', ['message_id' => '01HZSIG002', 'status' => 'failed']);
        $timestamp = (string) time();
        $body = json_encode($payload);

        $this->call(
            'POST',
            "/webhook/wa/{$this->secret}/status",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, 'secret-yang-salah'),
                'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
            ],
            $body,
        )->assertStatus(401);

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

    public function test_status_webhook_rejects_expired_timestamp(): void
    {
        $payload = $this->statusPayload('message.sent', ['message_id' => '01HZSIG003', 'status' => 'sent']);
        $timestamp = (string) (time() - 600);
        $body = json_encode($payload);

        $this->call(
            'POST',
            "/webhook/wa/{$this->secret}/status",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $this->secret),
                'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
            ],
            $body,
        )->assertStatus(401);
    }

    public function test_unified_endpoint_routes_message_events_to_status_handling(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZUNI001',
        ]);

        $this->postJson(
            "/webhook/wa/{$this->secret}",
            $this->statusPayload('message.delivered', ['message_id' => '01HZUNI001', 'status' => 'delivered'])
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_unified_endpoint_routes_device_events_to_device_handling(): void
    {
        $this->postJson(
            "/webhook/wa/{$this->secret}",
            ['event' => 'device.disconnected', 'data' => ['device_id' => $this->deviceId, 'reason' => 'logout']]
        )->assertOk();

        $this->assertSame('disconnected', Redis::get('wa:device:status'));
    }

    public function test_unified_endpoint_accepts_incoming_message_without_touching_logs(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZUNI002',
        ]);

        // Kalau "Message received" ikut dicentang di dashboard, event ini harus
        // dijawab 200 — bukan error yang lama-lama menonaktifkan webhook.
        $this->postJson(
            "/webhook/wa/{$this->secret}",
            ['event' => 'message.received', 'data' => ['sender' => '628123', 'type' => 'text', 'content' => 'halo']]
        )->assertOk();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

    public function test_unified_endpoint_rejects_wrong_secret(): void
    {
        $this->postJson(
            '/webhook/wa/secret-salah',
            $this->statusPayload('message.sent', ['message_id' => '01HZUNI003', 'status' => 'sent'])
        )->assertStatus(403);
    }
}
