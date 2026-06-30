<?php

namespace Tests\Feature\Services;

use App\Services\Wa\WaCircuitBreaker;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaCircuitBreakerTest extends TestCase
{
    private WaCircuitBreaker $breaker;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        $this->breaker = app(WaCircuitBreaker::class);
    }

    public function test_starts_closed(): void
    {
        $this->assertFalse($this->breaker->isOpen());
    }

    public function test_open_sets_state_and_metadata(): void
    {
        $this->breaker->open('test_reason');
        $this->assertTrue($this->breaker->isOpen());
        $this->assertEquals('open', Redis::get('wa:breaker:state'));
        $this->assertEquals('test_reason', Redis::get('wa:breaker:reason'));
        $this->assertNotNull(Redis::get('wa:breaker:opened_at'));
    }

    public function test_close_resets_state(): void
    {
        $this->breaker->open('test');
        $this->breaker->close();
        $this->assertFalse($this->breaker->isOpen());
        $this->assertEquals('closed', Redis::get('wa:breaker:state'));
        $this->assertNull(Redis::get('wa:breaker:opened_at'));
    }

    public function test_record_failure_trips_breaker_after_threshold(): void
    {
        config(['wa.breaker.failure_threshold' => 3]);
        $this->breaker->recordFailure();
        $this->assertFalse($this->breaker->isOpen());
        $this->breaker->recordFailure();
        $this->assertFalse($this->breaker->isOpen());
        $this->breaker->recordFailure();
        $this->assertTrue($this->breaker->isOpen());
    }

    public function test_record_success_resets_failure_counter(): void
    {
        config(['wa.breaker.failure_threshold' => 3]);
        $this->breaker->recordFailure();
        $this->breaker->recordFailure();
        $this->breaker->recordSuccess();
        $this->assertEquals(0, (int) Redis::get('wa:breaker:consecutive_failures'));
    }

    public function test_held_count_increments(): void
    {
        $this->breaker->incrementHeld();
        $this->assertEquals(1, (int) Redis::get('wa:breaker:held_count'));
    }

    public function test_held_count_resets_on_close(): void
    {
        $this->breaker->incrementHeld();
        $this->breaker->incrementHeld();
        $this->breaker->close();
        $this->assertEquals(0, (int) Redis::get('wa:breaker:held_count'));
    }
}
