<?php

namespace Tests\Feature\Services;

use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaHealthServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaHealthService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        $this->service = app(WaHealthService::class);
    }

    public function test_tiles_returns_six_items(): void
    {
        $this->assertCount(6, $this->service->tiles());
    }

    public function test_device_tile_is_danger_when_no_heartbeat(): void
    {
        $tiles = collect($this->service->tiles())->keyBy('key');
        $this->assertEquals('danger', $tiles['device']['level']);
    }

    public function test_device_tile_is_ok_when_recent_heartbeat(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        $tiles = collect($this->service->tiles())->keyBy('key');
        $this->assertEquals('ok', $tiles['device']['level']);
    }

    public function test_breaker_tile_is_danger_when_open(): void
    {
        app(WaCircuitBreaker::class)->open('test');
        $tiles = collect($this->service->tiles())->keyBy('key');
        $this->assertEquals('danger', $tiles['breaker']['level']);
    }

    public function test_overall_level_is_danger_when_any_tile_is_danger(): void
    {
        $tiles = $this->service->tiles(); // device = danger (no heartbeat)
        $this->assertEquals('danger', $this->service->overallLevel($tiles));
    }

    public function test_is_device_alive_false_when_no_heartbeat(): void
    {
        $this->assertFalse($this->service->isDeviceAlive());
    }

    public function test_is_device_alive_true_when_recent_heartbeat(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        $this->assertTrue($this->service->isDeviceAlive());
    }
}
