<?php

namespace Tests\Feature\Services;

use App\Services\Wa\WaMetrics;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaMetricsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    public function test_record_sent_increments_hourly_bucket(): void
    {
        WaMetrics::recordSent();
        $key = 'wa:stats:sent:' . now()->format('YmdH');
        $this->assertEquals(1, (int) Redis::get($key));
    }

    public function test_record_sent_sets_last_success_at(): void
    {
        WaMetrics::recordSent();
        $this->assertNotNull(Redis::get('wa:last_success_at'));
    }

    public function test_record_failed_increments_failed_bucket(): void
    {
        WaMetrics::recordFailed();
        $key = 'wa:stats:failed:' . now()->format('YmdH');
        $this->assertEquals(1, (int) Redis::get($key));
    }

    public function test_record_failed_does_not_set_last_success(): void
    {
        WaMetrics::recordFailed();
        $this->assertNull(Redis::get('wa:last_success_at'));
    }

    public function test_hourly_buckets_returns_correct_structure(): void
    {
        WaMetrics::recordSent();
        WaMetrics::recordFailed();
        $buckets = WaMetrics::hourlyBuckets(24);
        $this->assertArrayHasKey('labels', $buckets);
        $this->assertArrayHasKey('sent', $buckets);
        $this->assertArrayHasKey('failed', $buckets);
        $this->assertCount(24, $buckets['labels']);
    }
}
