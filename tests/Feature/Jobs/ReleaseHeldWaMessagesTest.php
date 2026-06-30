<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ReleaseHeldWaMessages;
use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ReleaseHeldWaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        Queue::fake();
    }

    public function test_dispatches_send_job_for_each_held_log(): void
    {
        WaSendLog::factory()->create(['status' => 'held', 'recipient_phone' => '628111', 'message_sent' => 'hello']);
        WaSendLog::factory()->create(['status' => 'held', 'recipient_phone' => '628222', 'message_sent' => 'world']);

        (new ReleaseHeldWaMessages())->handle();

        Queue::assertPushed(SendWaMessageJob::class, 2);
    }

    public function test_marks_held_logs_as_pending(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'held', 'message_sent' => 'x', 'recipient_phone' => '628111']);

        (new ReleaseHeldWaMessages())->handle();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'pending']);
    }

    public function test_resets_held_count_in_redis(): void
    {
        Redis::set('wa:breaker:held_count', 5);
        WaSendLog::factory()->create(['status' => 'held', 'message_sent' => 'x', 'recipient_phone' => '628111']);

        (new ReleaseHeldWaMessages())->handle();

        $this->assertEquals(0, (int) Redis::get('wa:breaker:held_count'));
    }

    public function test_does_nothing_when_no_held_logs(): void
    {
        (new ReleaseHeldWaMessages())->handle();

        Queue::assertNothingPushed();
    }
}
