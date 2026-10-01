<?php

namespace Tests\Feature\Jobs;

use App\Jobs\HeartbeatJob;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HeartbeatJobTest extends TestCase
{
    public function test_it_does_nothing_when_heartbeat_url_is_not_configured(): void
    {
        Http::fake();
        config(['services.heartbeat.url' => null]);

        (new HeartbeatJob)->handle();

        Http::assertNothingSent();
    }

    public function test_it_pings_the_configured_heartbeat_url(): void
    {
        Http::fake(['monitor.test/*' => Http::response('OK')]);
        config(['services.heartbeat.url' => 'https://monitor.test/api/push/abc123']);

        (new HeartbeatJob)->handle();

        Http::assertSent(fn ($request) => $request->url() === 'https://monitor.test/api/push/abc123');
    }

    public function test_a_failed_ping_does_not_throw(): void
    {
        Http::fake(['monitor.test/*' => fn () => throw new ConnectionException('timeout')]);
        config(['services.heartbeat.url' => 'https://monitor.test/api/push/abc123']);

        (new HeartbeatJob)->handle();

        $this->assertTrue(true);
    }

    public function test_it_runs_on_the_scheduled_lane(): void
    {
        $this->assertSame('scheduled', (new HeartbeatJob)->queue);
    }
}
