<?php

namespace Tests\Feature;

use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class FonnteWebhookTest extends TestCase
{
    use RefreshDatabase;
    private string $secret = 'test-secret-abc123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.fonnte.webhook_secret' => $this->secret]);
    }

    public function test_status_webhook_updates_log_to_sent(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367170',
        ]);

        $response = $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'id'     => '80367170',
            'status' => 'sent',
            'device' => '628123456789',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'sent',
        ]);
    }

    public function test_status_webhook_accepts_state_field_as_status(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'sending',
            'fonnte_message_id' => '164877791',
        ]);

        $response = $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'id'      => '164877791',
            'state'   => 'sent',
            'stateid' => '3EB05942A5BD322803039A',
            'device'  => '625190033890',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'sent',
        ]);
    }

    public function test_status_webhook_maps_numeric_state_two_to_sent(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'sending',
            'fonnte_message_id' => '3EB05942A5BD322803039A',
        ]);

        $response = $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'message_id' => '3EB05942A5BD322803039A',
            'state'      => 2,
            'device'     => '625190033890',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'sent',
        ]);
    }

    public function test_status_webhook_updates_log_to_failed(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367171',
        ]);

        $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'id'     => '80367171',
            'status' => 'failed',
            'device' => '628123456789',
        ]);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'failed',
        ]);
    }

    public function test_status_webhook_returns_403_for_wrong_secret(): void
    {
        $this->postJson('/webhook/fonnte/wrong-secret/status', [
            'id'     => '80367170',
            'status' => 'sent',
        ])->assertForbidden();
    }

    public function test_device_webhook_sets_circuit_open_on_disconnect(): void
    {
        Redis::flushdb();

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device'    => '628123456789',
            'status'    => 'disconnect',
            'timestamp' => now()->timestamp,
            'reason'    => 'logged out',
        ])->assertOk();

        $this->assertEquals('open', Redis::get('wa:breaker:state'));
    }

    public function test_device_webhook_clears_circuit_on_connect(): void
    {
        Redis::flushdb();
        Redis::set('wa:breaker:state', 'open');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device'    => '628123456789',
            'status'    => 'connect',
            'timestamp' => now()->timestamp,
        ])->assertOk();

        $this->assertEquals('closed', Redis::get('wa:breaker:state'));
    }

    public function test_status_webhook_ignores_unknown_status(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367199',
        ]);

        $response = $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'id'     => '80367199',
            'status' => 'unknown_status',
            'device' => '628123456789',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'queued',
        ]);
    }

    public function test_status_webhook_returns_ok_when_id_is_missing(): void
    {
        $response = $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'status' => 'sent',
            'device' => '628123456789',
        ]);

        $response->assertOk();
    }

    public function test_status_webhook_rate_limits_excessive_requests(): void
    {
        config(['services.fonnte.webhook_rate_limit' => 2]);

        $payload = ['id' => 'msg-rl-001', 'status' => 'sent', 'device' => '628123456789'];

        $this->postJson("/webhook/fonnte/{$this->secret}/status", $payload)->assertOk();
        $this->postJson("/webhook/fonnte/{$this->secret}/status", $payload)->assertOk();
        $this->postJson("/webhook/fonnte/{$this->secret}/status", $payload)->assertStatus(429);
    }

    public function test_device_webhook_rate_limits_excessive_requests(): void
    {
        config(['services.fonnte.webhook_rate_limit' => 2]);

        $payload = ['device' => '628123456789', 'status' => 'connect'];

        $this->postJson("/webhook/fonnte/{$this->secret}/device", $payload)->assertOk();
        $this->postJson("/webhook/fonnte/{$this->secret}/device", $payload)->assertOk();
        $this->postJson("/webhook/fonnte/{$this->secret}/device", $payload)->assertStatus(429);
    }

    public function test_device_webhook_ignores_event_from_mismatched_number(): void
    {
        Redis::flushdb();
        Redis::set('wa:device:number', '628111');
        Redis::set('wa:breaker:state', 'closed');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device' => '628999',
            'status' => 'disconnect',
            'reason' => 'logged out',
        ])->assertOk();

        // Breaker tidak ikut terbuka oleh nomor asing, nomor aktif tidak ketimpa.
        $this->assertNotSame('open', Redis::get('wa:breaker:state'));
        $this->assertSame('628111', Redis::get('wa:device:number'));
    }

    public function test_device_webhook_processes_matching_number(): void
    {
        Redis::flushdb();
        Redis::set('wa:device:number', '628111');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device' => '628111',
            'status' => 'disconnect',
            'reason' => 'logged out',
        ])->assertOk();

        $this->assertSame('open', Redis::get('wa:breaker:state'));
    }

    public function test_device_webhook_processes_when_no_active_number_yet(): void
    {
        Redis::flushdb();

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device' => '628111',
            'status' => 'connect',
        ])->assertOk();

        $this->assertSame('closed', Redis::get('wa:breaker:state'));
    }

    public function test_status_webhook_skips_duplicate_message_id(): void
    {
        Redis::flushdb();

        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => 'msg-dedup-001',
        ]);

        $payload = ['id' => 'msg-dedup-001', 'status' => 'sent', 'device' => '628123456789'];

        // First call processes and updates status to sent
        $this->postJson("/webhook/fonnte/{$this->secret}/status", $payload)->assertOk();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);

        // Refresh first so Eloquent sees status='sent', then update to 'queued' marks it dirty
        $log->refresh();
        $log->update(['status' => 'queued']);

        // Second call with same message_id must be skipped (dedup)
        $this->postJson("/webhook/fonnte/{$this->secret}/status", $payload)->assertOk();
        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

}
