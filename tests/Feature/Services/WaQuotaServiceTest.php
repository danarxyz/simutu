<?php

namespace Tests\Feature\Services;

use App\Services\WaQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WaQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_remaining_handles_cached_string_quota_without_throwing_type_error(): void
    {
        // Put a string in the cache
        Cache::put('fonnte_device_quota', '750', 300);

        $quotaService = app(WaQuotaService::class);

        // This should not throw a TypeError and should return an integer
        $remaining = $quotaService->remaining();

        $this->assertIsInt($remaining);
        $this->assertLessThanOrEqual(750, $remaining);
    }
}
