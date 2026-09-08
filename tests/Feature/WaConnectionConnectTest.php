<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaConnectionConnectTest extends TestCase
{
    use RefreshDatabase;

    private string $deviceId = '01HZDEVICE0000000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        config(['services.kaiwa.base_url' => 'https://kaiwa.test/api/v1']);
    }

    private function service(): WaConnectionService
    {
        return app(WaConnectionService::class);
    }

    public function test_success_saves_credentials_secret_and_redis_state(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => true, 'phone_number' => '628111', 'name' => 'RS'],
            ]),
        ]);

        $result = $this->service()->connect('new-key', $this->deviceId);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['connected']);
        $this->assertSame('628111', $result['device']);
        $this->assertSame('new-key', Setting::get(SettingKey::KaiwaApiKey));
        $this->assertSame($this->deviceId, Setting::get(SettingKey::KaiwaDeviceId));
        $this->assertNotSame('', Setting::get(SettingKey::WaWebhookSecret));
        $this->assertSame('628111', Redis::get('wa:device:number'));
        Http::assertSent(fn ($req) => $req->header('X-API-Key')[0] === 'new-key');
    }

    public function test_empty_input_rejected_without_changes(): void
    {
        $result = $this->service()->connect('   ', '  ');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::KaiwaApiKey));
        Http::assertNothingSent();
    }

    public function test_invalid_credentials_save_nothing(): void
    {
        Http::fake(['kaiwa.test/api/v1/devices/*/health' => Http::response(['status' => 'error'], 401)]);

        $result = $this->service()->connect('bad-key', $this->deviceId);

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::KaiwaApiKey));
        $this->assertNull(Redis::get('wa:device:number'));
    }

    public function test_unreachable_provider_saves_nothing(): void
    {
        Http::fake(['kaiwa.test/api/v1/devices/*/health' => fn () => throw new \RuntimeException('timeout')]);

        $result = $this->service()->connect('any-key', $this->deviceId);

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::KaiwaApiKey));
    }

    public function test_valid_credentials_but_device_disconnected_saves_and_flags(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => false, 'status' => 'disconnected', 'phone_number' => '628111', 'name' => 'RS'],
            ]),
        ]);

        $result = $this->service()->connect('new-key', $this->deviceId);

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['connected']);
        $this->assertSame('new-key', Setting::get(SettingKey::KaiwaApiKey));
    }

    public function test_connect_names_the_api_key_as_the_problem(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response(['status' => 'error'], 401),
            'kaiwa.test/api/v1/auth/verify' => Http::response(['status' => 'error', 'message' => 'Unauthorized'], 401),
        ]);

        $result = app(WaConnectionService::class)->connect('kunci-salah', '01HZDEVICE0000000000000000');

        $this->assertFalse($result['ok']);
        $this->assertSame('API key tidak dikenali', $result['title']);
    }

    public function test_connect_names_the_device_id_as_the_problem(): void
    {
        // API key diterima, tapi device tidak ditemukan — dulu kedua kasus ini
        // menghasilkan pesan yang sama dan admin tidak tahu mana yang salah.
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response(['status' => 'error'], 404),
            'kaiwa.test/api/v1/auth/verify' => Http::response(['status' => 'success', 'client' => 'Internal'], 200),
        ]);

        $result = app(WaConnectionService::class)->connect('kunci-benar', '01HZSALAH00000000000000000');

        $this->assertFalse($result['ok']);
        $this->assertSame('ID perangkat tidak dikenali', $result['title']);
        $this->assertStringContainsString('Internal', $result['message']);
    }
}
