<?php

namespace Tests\Feature\Services;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaConnectionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::flushdb();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
    }

    public function test_refresh_status_returns_actionable_message_when_credentials_are_missing(): void
    {
        config(['services.kaiwa.api_key' => null, 'services.kaiwa.device_id' => null]);

        $result = app(WaConnectionService::class)->refreshStatus();

        $this->assertFalse($result['ok']);
        $this->assertSame('WhatsApp belum diatur', $result['title']);
    }

    public function test_refresh_status_updates_local_connection_state_when_device_is_connected(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => true, 'phone_number' => '628123456789', 'name' => 'SIMUTU'],
            ]),
        ]);

        $result = app(WaConnectionService::class)->refreshStatus();

        $this->assertTrue($result['ok']);
        $this->assertSame('connected', Redis::get('wa:device:status'));
        $this->assertNotNull(Redis::get('wa:device:last_seen_at'));
        $this->assertSame('628123456789', Redis::get('wa:device:number'));
    }

    public function test_refresh_status_flags_disconnected_device(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => false, 'status' => 'disconnected'],
            ]),
        ]);

        $result = app(WaConnectionService::class)->refreshStatus();

        $this->assertFalse($result['ok']);
        $this->assertSame('disconnected', Redis::get('wa:device:status'));
    }

    public function test_forget_runtime_status_removes_cached_connection_state(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        Redis::set('wa:device:status', 'connected');
        Redis::set('wa:quota:remaining', 500);

        app(WaConnectionService::class)->forgetRuntimeStatus();

        $this->assertNull(Redis::get('wa:device:last_seen_at'));
        $this->assertNull(Redis::get('wa:device:status'));
        $this->assertNull(Redis::get('wa:quota:remaining'));
    }

    public function test_webhook_urls_generate_and_persist_a_secret(): void
    {
        config(['app.url' => 'https://simutu.test']);

        $result = app(WaConnectionService::class)->webhookUrls();

        $secret = Setting::get(SettingKey::WaWebhookSecret);
        $this->assertNotSame('', $secret);
        $this->assertSame("https://simutu.test/webhook/wa/{$secret}/status", $result['status_url']);
        $this->assertSame("https://simutu.test/webhook/wa/{$secret}/device", $result['device_url']);
    }

    public function test_webhook_urls_reuse_existing_secret(): void
    {
        config(['app.url' => 'https://simutu.test']);
        Setting::updateOrCreate(['key' => SettingKey::WaWebhookSecret->value], ['value' => 'fixed-secret']);

        $result = app(WaConnectionService::class)->webhookUrls();

        $this->assertSame('https://simutu.test/webhook/wa/fixed-secret/status', $result['status_url']);
    }

    public function test_reconnect_device_returns_qr_for_display(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/reconnect' => Http::response([
                'status' => 'success',
                'data' => ['qr_code' => 'data:image/png;base64,AAA', 'expires_in' => 60],
            ]),
        ]);

        $result = app(WaConnectionService::class)->reconnectDevice();

        $this->assertTrue($result['ok']);
        $this->assertSame('data:image/png;base64,AAA', $result['qr_code']);
    }

    public function test_reconnect_device_explains_conflict_when_already_connected(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/reconnect' => Http::response([
                'status' => 'error',
                'message' => 'Device is already connected.',
            ], 409),
        ]);

        $result = app(WaConnectionService::class)->reconnectDevice();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('masih terhubung', $result['message']);
    }
}
