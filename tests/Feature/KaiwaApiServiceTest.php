<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\KaiwaApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KaiwaApiServiceTest extends TestCase
{
    use RefreshDatabase;

    private KaiwaApiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
        $this->service = new KaiwaApiService;
    }

    public function test_send_returns_message_id_and_quota(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/messages' => Http::response([
                'status' => 'success',
                'message' => 'Message queued successfully',
                'data' => ['message_id' => '01HZMSG', 'status' => 'queued', 'quota_remaining' => 999],
            ], 202),
        ]);

        $result = $this->service->send('08123456789', 'Halo');

        $this->assertTrue($result['ok']);
        $this->assertSame('01HZMSG', $result['message_id']);
        $this->assertSame(999, $result['quota_remaining']);
        Http::assertSent(fn ($req) => $req->url() === 'https://kaiwa.test/api/v1/messages'
            && $req->header('X-API-Key')[0] === 'test-key'
            && $req['to'] === '628123456789'
            && $req['type'] === 'text'
            && $req['content']['text'] === 'Halo'
            && $req['device_id'] === '01HZDEVICE0000000000000000'
        );
    }

    public function test_send_reports_error_message_on_quota_exceeded(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/messages' => Http::response([
                'status' => 'error',
                'message' => 'Daily message quota exceeded',
                'data' => ['daily_limit' => 1000, 'used_today' => 1000, 'requested' => 1],
            ], 429),
        ]);

        $result = $this->service->send('628123456789', 'Halo');

        $this->assertFalse($result['ok']);
        $this->assertSame('Daily message quota exceeded', $result['error']);
        $this->assertSame(429, $result['http_status']);
    }

    public function test_normalize_e164_strips_leading_zero_and_symbols(): void
    {
        $this->assertSame('628123456789', KaiwaApiService::normalizeE164('08123456789'));
        $this->assertSame('628123456789', KaiwaApiService::normalizeE164('+62 812-3456-789'));
        $this->assertSame('628123456789', KaiwaApiService::normalizeE164('628123456789'));
    }

    public function test_get_device_health_maps_connection_state(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => [
                    'device_id' => '01HZDEVICE0000000000000000',
                    'name' => 'SIMUTU',
                    'status' => 'connected',
                    'is_connected' => true,
                    'phone_number' => '628123456789',
                    'battery_level' => 85,
                ],
            ]),
        ]);

        $result = $this->service->getDeviceHealth();

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['connected']);
        $this->assertSame('628123456789', $result['phone_number']);
    }

    public function test_reconnect_device_returns_qr(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/reconnect' => Http::response([
                'status' => 'success',
                'data' => ['qr_code' => 'data:image/png;base64,AAA', 'expires_in' => 60],
            ]),
        ]);

        $result = $this->service->reconnectDevice();

        $this->assertTrue($result['ok']);
        $this->assertSame('data:image/png;base64,AAA', $result['qr_code']);
        $this->assertSame(60, $result['expires_in']);
    }

    public function test_reconnect_device_reports_conflict_when_already_connected(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/reconnect' => Http::response([
                'status' => 'error',
                'message' => 'Device is already connected.',
            ], 409),
        ]);

        $result = $this->service->reconnectDevice();

        $this->assertFalse($result['ok']);
        $this->assertSame(409, $result['http_status']);
    }

    public function test_api_key_reads_from_settings_when_present(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::KaiwaApiKey->value], ['value' => 'db-key']);

        $this->assertSame('db-key', KaiwaApiService::apiKey());
    }

    public function test_api_key_falls_back_to_config_when_settings_empty(): void
    {
        config(['services.kaiwa.api_key' => 'env-key']);

        $this->assertSame('env-key', KaiwaApiService::apiKey());
    }

    public function test_device_health_uses_api_key_override(): void
    {
        Http::fake(['kaiwa.test/api/v1/devices/*/health' => Http::response(['status' => 'success', 'data' => ['is_connected' => false]])]);

        $this->service->getDeviceHealth('01HZOTHER0000000000000000', 'override-key');

        Http::assertSent(fn ($req) => $req->header('X-API-Key')[0] === 'override-key'
            && str_contains($req->url(), '01HZOTHER0000000000000000')
        );
    }

    public function test_verify_api_key_reports_client(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/auth/verify' => Http::response([
                'status' => 'success',
                'client' => 'Internal',
                'plan' => 'enterprise',
            ], 200),
        ]);

        $result = $this->service->verifyApiKey();

        $this->assertTrue($result['ok']);
        $this->assertSame('Internal', $result['client']);
        Http::assertSent(fn ($req) => $req->header('X-API-Key')[0] === 'test-key');
    }

    public function test_verify_api_key_reports_rejection(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/auth/verify' => Http::response(['status' => 'error', 'message' => 'Unauthorized'], 401),
        ]);

        $result = $this->service->verifyApiKey();

        $this->assertFalse($result['ok']);
        $this->assertSame('Unauthorized', $result['error']);
    }
}
