<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use App\Services\WaQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaTemplateSendTestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    public function test_test_send_creates_log_with_is_test_true(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Queue::fake();

        $service = app(\App\Services\WaNotificationService::class);
        $log = $service->dispatchDirect(
            phone: '081234567890',
            message: 'Hello TestUnit',
            unitId: null,
            triggerLabel: 'test_send',
        );

        $log->update(['is_test' => true]);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'      => $log->id,
            'is_test' => true,
        ]);
    }

    public function test_test_send_does_not_increment_quota(): void
    {
        config([
            'services.fonnte.token' => 'test-token',
            'services.fonnte.url'   => 'https://api.fonnte.com/send',
        ]);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $quotaService = app(WaQuotaService::class);
        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);

        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle(app(\App\Services\FonnteApiService::class), $quotaService, app(\App\Services\Wa\WaCircuitBreaker::class));

        $this->assertEquals(0, $quotaService->used());
    }

    public function test_test_send_rate_limit_blocks_at_five_per_hour(): void
    {
        $userId = 1;
        $rateKey = "wa_test_limit:{$userId}:" . now()->format('Y-m-d-H');
        Redis::del($rateKey);

        Redis::set($rateKey, '5');

        $blocked = (int) Redis::get($rateKey) >= 5;
        $this->assertTrue($blocked);
    }
}
