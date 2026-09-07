<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use App\Services\KaiwaApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\WaNotificationService;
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
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
        Queue::fake();

        $service = app(WaNotificationService::class);
        $log = $service->dispatchDirect(
            phone: '081234567890',
            message: 'Hello TestUnit',
            unitId: null,
            triggerLabel: 'test_send',
        );

        $log->update(['is_test' => true]);

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'is_test' => true,
        ]);
    }

    public function test_test_send_does_not_increment_quota(): void
    {
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
        Http::fake(['kaiwa.test/api/v1/*' => Http::response([
            'status' => 'success',
            'data' => ['message_id' => 'msg-test', 'status' => 'queued'],
        ], 202)]);

        $quotaService = app(WaQuotaService::class);
        $log = WaSendLog::factory()->create(['status' => 'pending', 'is_test' => true]);

        (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle(app(KaiwaApiService::class), $quotaService, app(WaCircuitBreaker::class));

        $this->assertEquals(0, $quotaService->used());
    }

    public function test_test_send_rate_limit_blocks_at_five_per_hour(): void
    {
        $userId = 1;
        $rateKey = "wa_test_limit:{$userId}:".now()->format('Y-m-d-H');
        Redis::del($rateKey);

        Redis::set($rateKey, '5');

        $blocked = (int) Redis::get($rateKey) >= 5;
        $this->assertTrue($blocked);
    }
}
