<?php

namespace Tests\Feature\Jobs;

use App\Jobs\PollWaDevice;
use App\Services\KaiwaApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class PollWaDeviceTest extends TestCase
{
    use RefreshDatabase;

    private WaCircuitBreaker $breaker;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
        $this->breaker = app(WaCircuitBreaker::class);
    }

    public function test_closes_breaker_when_device_confirmed_connected(): void
    {
        $this->breaker->open('poll:device_connection_failed');

        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => true, 'phone_number' => '6280000000000'],
            ], 200),
        ]);

        app(PollWaDevice::class)->handle(
            app(KaiwaApiService::class),
            $this->breaker,
            app(WaConnectionService::class),
        );

        $this->assertFalse($this->breaker->isOpen());
    }

    public function test_opens_breaker_when_device_disconnected(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => false, 'status' => 'disconnected'],
            ], 200),
        ]);

        app(PollWaDevice::class)->handle(
            app(KaiwaApiService::class),
            $this->breaker,
            app(WaConnectionService::class),
        );

        $this->assertTrue($this->breaker->isOpen());
    }

    public function test_skips_when_provider_not_configured(): void
    {
        config(['services.kaiwa.api_key' => '', 'services.kaiwa.device_id' => '']);
        Http::fake();

        app(PollWaDevice::class)->handle(
            app(KaiwaApiService::class),
            $this->breaker,
            app(WaConnectionService::class),
        );

        Http::assertNothingSent();
        $this->assertFalse($this->breaker->isOpen());
    }
}
