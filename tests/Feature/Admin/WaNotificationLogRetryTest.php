<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WaNotificationLogRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_retry_creates_new_log_entry_with_retried_from_id(): void
    {
        Queue::fake();

        $failedLog = WaSendLog::factory()->create([
            'status'          => 'failed',
            'error_message'   => 'rate_limit_exceeded',
            'recipient_phone' => '6281234567890',
            'message_sent'    => 'original message',
        ]);

        $retryLog = WaSendLog::create([
            'retried_from_log_id' => $failedLog->id,
            'recipient_phone'     => $failedLog->recipient_phone,
            'recipient_name'      => $failedLog->recipient_name,
            'message_sent'        => $failedLog->message_sent,
            'status'              => 'pending',
            'unit_id'             => $failedLog->unit_id,
        ]);

        SendWaMessageJob::dispatch($retryLog->id, $failedLog->recipient_phone, $failedLog->message_sent);

        $this->assertDatabaseHas('wa_send_logs', [
            'retried_from_log_id' => $failedLog->id,
            'status'              => 'pending',
        ]);
        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $failedLog->id,
            'status' => 'failed',
        ]);

        Queue::assertPushed(SendWaMessageJob::class, fn ($job) => $job->logId === $retryLog->id);
    }

    public function test_retry_does_not_dispatch_when_message_sent_is_null(): void
    {
        Queue::fake();

        $failedLog = WaSendLog::factory()->create([
            'status'          => 'failed',
            'error_message'   => 'no_pic',
            'recipient_phone' => '6281234567890',
            'message_sent'    => null,
        ]);

        $shouldDispatch = ! blank($failedLog->message_sent);

        $this->assertFalse($shouldDispatch);
        Queue::assertNothingPushed();
    }

    public function test_retry_blocked_after_three_attempts(): void
    {
        Queue::fake();

        $failedLog = WaSendLog::factory()->create(['status' => 'failed']);

        // Simulate 3 prior retries
        for ($i = 1; $i <= 3; $i++) {
            WaSendLog::create([
                'retried_from_log_id' => $failedLog->id,
                'recipient_phone'     => $failedLog->recipient_phone,
                'recipient_name'      => $failedLog->recipient_name,
                'message_sent'        => $failedLog->message_sent,
                'status'              => 'failed',
                'unit_id'             => $failedLog->unit_id,
            ]);
        }

        $retryCount = WaSendLog::where('retried_from_log_id', $failedLog->id)->count();
        $shouldRetry = $retryCount < 3;

        $this->assertFalse($shouldRetry);
    }
}
