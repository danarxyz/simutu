<?php

namespace Tests\Feature\Console;

use Tests\TestCase;

class HorizonConfigurationTest extends TestCase
{
    public function test_horizon_monitors_all_named_queues(): void
    {
        $this->assertSame(60, config('horizon.waits.redis:default'));
        $this->assertSame(120, config('horizon.waits.redis:exports'));
        $this->assertSame(60, config('horizon.waits.redis:scheduled'));
        $this->assertSame(30, config('horizon.waits.redis:wa'));
    }

    public function test_export_supervisor_timeout_is_below_redis_retry_after(): void
    {
        $this->assertLessThan(
            config('queue.connections.redis.retry_after'),
            config('horizon.defaults.supervisor-exports.timeout'),
            'Horizon exports timeout must be lower than Redis retry_after to prevent duplicate long-running exports.'
        );
    }
}
