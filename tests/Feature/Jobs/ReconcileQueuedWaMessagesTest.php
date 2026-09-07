<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ReconcileQueuedWaMessages;
use App\Models\WaSendLog;
use App\Services\KaiwaApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReconcileQueuedWaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
    }

    private function queuedLog(string $messageId, int $minutesAgo = 30): WaSendLog
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => $messageId,
        ]);

        // updated_at diisi langsung: Eloquent akan menimpanya kalau lewat save().
        WaSendLog::where('id', $log->id)->update(['updated_at' => now()->subMinutes($minutesAgo)]);

        return $log->refresh();
    }

    private function fakeStatus(string $messageId, array $data): void
    {
        Http::fake([
            "kaiwa.test/api/v1/messages/{$messageId}" => Http::response([
                'status' => 'success',
                'data' => $data,
            ], 200),
        ]);
    }

    public function test_marks_delivered_message_as_sent(): void
    {
        $log = $this->queuedLog('01HZMSG_DELIVERED');
        $this->fakeStatus('01HZMSG_DELIVERED', ['id' => '01HZMSG_DELIVERED', 'status' => 'delivered']);

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_records_failure_reason_reported_by_provider(): void
    {
        $log = $this->queuedLog('01HZMSG_FAILED');
        $this->fakeStatus('01HZMSG_FAILED', [
            'id' => '01HZMSG_FAILED',
            'status' => 'failed',
            'error' => 'Not a WhatsApp user',
        ]);

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'failed',
            'error_message' => 'Not a WhatsApp user',
        ]);
    }

    public function test_leaves_a_message_still_queued_at_the_provider_alone(): void
    {
        $log = $this->queuedLog('01HZMSG_PENDING');
        $this->fakeStatus('01HZMSG_PENDING', ['id' => '01HZMSG_PENDING', 'status' => 'queued']);

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

    public function test_respects_the_grace_period_so_webhooks_get_the_first_chance(): void
    {
        $this->queuedLog('01HZMSG_FRESH', minutesAgo: 1);
        Http::fake();

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        Http::assertNothingSent();
    }

    public function test_gives_up_on_a_message_the_provider_never_resolves(): void
    {
        $log = $this->queuedLog('01HZMSG_STALE', minutesAgo: 60 * 30);
        $this->fakeStatus('01HZMSG_STALE', ['id' => '01HZMSG_STALE', 'status' => 'queued']);

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('reconcile_timeout', (string) $log->error_message);
    }

    public function test_does_not_mark_anything_failed_when_provider_is_unreachable(): void
    {
        $log = $this->queuedLog('01HZMSG_OFFLINE');
        Http::fake(fn () => throw new ConnectionException('koneksi putus'));

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'queued']);
    }

    public function test_skips_entirely_when_provider_is_not_configured(): void
    {
        config(['services.kaiwa.api_key' => '']);
        $this->queuedLog('01HZMSG_NOCONF');
        Http::fake();

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        Http::assertNothingSent();
    }

    public function test_ignores_logs_that_never_reached_the_provider(): void
    {
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => null,
        ]);
        WaSendLog::where('id', $log->id)->update(['updated_at' => now()->subHour()]);
        Http::fake();

        (new ReconcileQueuedWaMessages)->handle(app(KaiwaApiService::class));

        Http::assertNothingSent();
    }
}
