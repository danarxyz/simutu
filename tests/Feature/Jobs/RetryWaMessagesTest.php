<?php

namespace Tests\Feature\Jobs;

use App\Jobs\RetryWaMessages;
use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RetryWaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_creates_new_retry_log_and_dispatches_job(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'failed', 'message_sent' => 'hello', 'recipient_phone' => '628111']);

        (new RetryWaMessages([$log->id]))->handle();

        Queue::assertPushed(SendWaMessageJob::class, 1);
        $this->assertDatabaseHas('wa_send_logs', ['retried_from_log_id' => $log->id, 'status' => 'pending']);
    }

    public function test_paces_multiple_retries(): void
    {
        $logs = WaSendLog::factory()->count(3)->create(['status' => 'failed', 'message_sent' => 'x', 'recipient_phone' => '628111']);

        (new RetryWaMessages($logs->pluck('id')->all()))->handle();

        Queue::assertPushed(SendWaMessageJob::class, 3);
    }
}
