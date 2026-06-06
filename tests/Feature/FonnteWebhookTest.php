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
        Redis::del('wa_circuit_open');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device'    => '628123456789',
            'status'    => 'disconnect',
            'timestamp' => now()->timestamp,
            'reason'    => 'logged out',
        ])->assertOk();

        $this->assertTrue((bool) Redis::exists('wa_circuit_open'));
    }

    public function test_device_webhook_clears_circuit_on_connect(): void
    {
        Redis::set('wa_circuit_open', '1');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device'    => '628123456789',
            'status'    => 'connect',
            'timestamp' => now()->timestamp,
        ])->assertOk();

        $this->assertFalse((bool) Redis::exists('wa_circuit_open'));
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
}
