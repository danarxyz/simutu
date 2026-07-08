<?php

namespace Tests\Feature\Jobs;

use App\Jobs\PollFonnteDevice;
use App\Services\Wa\WaCircuitBreaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class PollFonnteDeviceTest extends TestCase
{
    use RefreshDatabase;

    private WaCircuitBreaker $breaker;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        $this->breaker = app(WaCircuitBreaker::class);
    }

    public function test_closes_breaker_when_device_confirmed_connected(): void
    {
        $this->breaker->open('poll:device_connection_failed');

        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '6280000000000'], 200),
        ]);

        app(PollFonnteDevice::class)->handle(
            app(\App\Services\FonnteApiService::class),
            $this->breaker,
            app(\App\Services\Wa\WaConnectionService::class),
        );

        $this->assertFalse($this->breaker->isOpen());
    }
}
