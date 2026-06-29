<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaConnectionSwitchTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    private function service(): WaConnectionService
    {
        return app(WaConnectionService::class);
    }

    public function test_success_saves_token_secret_redis_and_registers_webhook(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'connect', 'quota' => '900']),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        $result = $this->service()->switchToken('new-token');

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['connected']);
        $this->assertSame('628111', $result['device']);
        $this->assertSame('new-token', Setting::get(SettingKey::FonnteToken));
        $this->assertNotSame('', Setting::get(SettingKey::FonnteWebhookSecret));
        $this->assertSame('628111', Redis::get('wa:device:number'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'update-device') && $req->header('Authorization')[0] === 'new-token');
    }

    public function test_empty_token_rejected_without_changes(): void
    {
        $result = $this->service()->switchToken('   ');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
        Http::assertNothingSent();
    }

    public function test_invalid_token_saves_nothing(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => false])]);

        $result = $this->service()->switchToken('bad-token');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
        $this->assertNull(Redis::get('wa:device:number'));
    }

    public function test_unreachable_fonnte_saves_nothing(): void
    {
        Http::fake(['api.fonnte.com/device' => fn () => throw new \RuntimeException('timeout')]);

        $result = $this->service()->switchToken('any-token');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
    }

    public function test_webhook_registration_failure_saves_nothing(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'connect']),
            'api.fonnte.com/update-device' => Http::response(['status' => false]),
        ]);

        $result = $this->service()->switchToken('new-token');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
        $this->assertNull(Redis::get('wa:device:number'));
    }

    public function test_token_valid_but_device_disconnected_saves_and_flags(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'disconnect']),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        $result = $this->service()->switchToken('new-token');

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['connected']);
        $this->assertSame('new-token', Setting::get(SettingKey::FonnteToken));
    }
}
