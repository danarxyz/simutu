<?php

namespace Tests\Feature\Services;

use App\Services\WaQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    public function test_remaining_is_capped_by_provider_quota(): void
    {
        $quotaService = app(WaQuotaService::class);
        $quotaService->rememberProviderQuota(750);

        $remaining = $quotaService->remaining();

        $this->assertIsInt($remaining);
        $this->assertLessThanOrEqual(750, $remaining);
    }

    public function test_remaining_falls_back_to_soft_cap_when_provider_quota_unknown(): void
    {
        $quotaService = app(WaQuotaService::class);

        $this->assertIsInt($quotaService->remaining());
        $this->assertSame($quotaService->cap(), $quotaService->remaining());
    }
}
