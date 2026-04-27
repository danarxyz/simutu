<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendWaMessageJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.fonnte.token' => 'test-token',
            'services.fonnte.url'   => 'https://api.fonnte.com/send',
        ]);
    }

    public function test_job_updates_log_to_sent_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        (new SendWaMessageJob($log->id, '6281234567890', 'Test message'))->handle();

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'sent',
        ]);
        $this->assertNotNull($log->fresh()->sent_at);
    }

    public function test_job_updates_log_to_failed_on_api_error(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['reason' => 'invalid token'], 400),
        ]);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        $job = new SendWaMessageJob($log->id, '6281234567890', 'Test message');

        try {
            $job->handle();
            $this->fail('Expected RuntimeException was not thrown');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Fonnte API error', $e->getMessage());
        }

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'failed',
        ]);
    }

    public function test_job_sends_correct_payload_to_fonnte(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);
        config(['services.fonnte.token' => 'secret-token', 'services.fonnte.url' => 'https://api.fonnte.com/send']);

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        (new SendWaMessageJob($log->id, '6281234567890', 'Hello unit!'))->handle();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->header('Authorization')[0] === 'secret-token'
                && $request['target'] === '6281234567890'
                && $request['message'] === 'Hello unit!';
        });
    }

    public function test_job_does_nothing_when_log_not_found(): void
    {
        Http::fake();

        $job = new SendWaMessageJob(99999, '6281234567890', 'Test');
        $job->handle();

        Http::assertNothingSent();
    }
}
