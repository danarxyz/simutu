<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class WaQuotaService
{
    private const TIER_1 = [
        WaEventType::RevisionRequestSubmitted,
        WaEventType::SubmissionLocked,
    ];

    private const TIER_2_MIN_REMAINING = 50;

    private const DEVICE_CACHE_TTL = 300; // 5 menit

    public function __construct(private readonly FonnteApiService $fonnte) {}

    public function remaining(): int
    {
        $fonnteRemaining = $this->fonnteQuota();

        if ($fonnteRemaining !== null) {
            return max(0, min($fonnteRemaining, $this->softCapRemaining()));
        }

        return $this->softCapRemaining();
    }

    private function fonnteQuota(): ?int
    {
        return Cache::remember('fonnte_device_quota', self::DEVICE_CACHE_TTL, function () {
            try {
                $profile = $this->fonnte->getDeviceProfile();

                if (($profile['status'] ?? false) === true) {
                    return (int) ($profile['quota'] ?? 0);
                }
            } catch (\Throwable) {
                // Fonnte unreachable — fallback ke soft cap
            }

            return null;
        });
    }

    public function redisKey(): string
    {
        return 'wa_quota:'.now()->format('Y-m');
    }

    public function dailyRedisKey(): string
    {
        return 'wa_quota_daily:'.now()->format('Y-m-d');
    }

    public function increment(): void
    {
        Redis::incr($this->redisKey());
        $ttl = now()->endOfMonth()->addDays(3)->timestamp - now()->timestamp;
        Redis::expire($this->redisKey(), $ttl);

        Redis::incr($this->dailyRedisKey());
        Redis::expire($this->dailyRedisKey(), 86400 * 2);

        // Invalidate cache quota Fonnte agar next check fresh
        Cache::forget('fonnte_device_quota');
    }

    public function used(): int
    {
        return (int) (Redis::get($this->redisKey()) ?? 0);
    }

    public function usedToday(): int
    {
        return (int) (Redis::get($this->dailyRedisKey()) ?? 0);
    }

    public function cap(): int
    {
        return (int) Setting::get(SettingKey::WaMonthlyCap);
    }

    public function dailyCap(): int
    {
        return (int) ceil($this->cap() / 30);
    }

    private function softCapRemaining(): int
    {
        return max(0, $this->cap() - $this->used());
    }

    public function isAllowed(WaEventType $event): bool
    {
        if (in_array($event, self::TIER_1, strict: true)) {
            return true;
        }

        return $this->remaining() > self::TIER_2_MIN_REMAINING;
    }

    public function isWarning(): bool
    {
        return $this->remaining() <= (int) Setting::get(SettingKey::WaQuotaWarningThreshold);
    }

    public function isCritical(): bool
    {
        return $this->remaining() <= self::TIER_2_MIN_REMAINING;
    }
}
