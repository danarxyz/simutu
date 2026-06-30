<?php

namespace Tests\Feature\Services;

use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
        Cache::forget('fonnte_device_quota');
    }

    public function test_refresh_status_returns_actionable_message_when_token_is_missing(): void
    {
        config(['services.fonnte.token' => null]);

        $result = app(WaConnectionService::class)->refreshStatus();

        $this->assertFalse($result['ok']);
        $this->assertSame('Token WhatsApp belum diatur', $result['title']);
    }

    public function test_refresh_status_updates_local_connection_state_when_device_is_connected(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        Http::fake([
            'api.fonnte.com/device' => Http::response([
                'status' => true,
                'device' => '628123456789',
                'quota' => '750',
                'name' => 'SIMUTU',
            ]),
        ]);

        $result = app(WaConnectionService::class)->refreshStatus();

        $this->assertTrue($result['ok']);
        $this->assertSame('connected', Redis::get('wa:device:status'));
        $this->assertNotNull(Redis::get('wa:device:last_seen_at'));
        $this->assertSame('750', Redis::get('wa:quota:fonnte_remaining'));
    }

    public function test_forget_runtime_status_removes_cached_connection_state(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        Redis::set('wa:device:status', 'connected');
        Redis::set('wa:quota:fonnte_remaining', 500);
        Cache::put('fonnte_device_quota', 500, 300);

        app(WaConnectionService::class)->forgetRuntimeStatus();

        $this->assertNull(Redis::get('wa:device:last_seen_at'));
        $this->assertNull(Redis::get('wa:device:status'));
        $this->assertNull(Redis::get('wa:quota:fonnte_remaining'));
        $this->assertFalse(Cache::has('fonnte_device_quota'));
    }

    public function test_register_webhooks_uses_current_device_profile(): void
    {
        config([
            'app.url' => 'https://simutu.test',
            'services.fonnte.token' => 'test-token',
            'services.fonnte.webhook_secret' => 'secret-value',
        ]);

        Http::fake([
            'api.fonnte.com/device' => Http::response([
                'status' => true,
                'device' => '628123456789',
                'quota' => '750',
                'name' => 'SIMUTU',
            ]),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertTrue($result['ok']);
        $this->assertStringNotContainsStringIgnoringCase('webhook', $result['title']);
        $this->assertStringNotContainsStringIgnoringCase('webhook', $result['message']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.fonnte.com/update-device'
            && $request['webhookstatus'] === 'https://simutu.test/webhook/fonnte/secret-value/status'
            && $request['webhookconnect'] === 'https://simutu.test/webhook/fonnte/secret-value/device'
        );
    }
}
