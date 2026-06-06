<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Models\Setting;
use Illuminate\Support\Facades\Redis;

class WaQuotaService
{
    private const TIER_1 = [
        WaEventType::RevisionRequestSubmitted,
        WaEventType::SubmissionLocked,
    ];

    private const TIER_2_MIN_REMAINING = 50;

    public function redisKey(): string
    {
        return 'wa_quota:'.now()->format('Y-m');
    }

    public function increment(): void
    {
        Redis::incr($this->redisKey());
        $ttl = now()->endOfMonth()->addDays(3)->timestamp - now()->timestamp;
        Redis::expire($this->redisKey(), $ttl);
    }

    public function used(): int
    {
        return (int) (Redis::get($this->redisKey()) ?? 0);
    }

    public function cap(): int
    {
        return (int) Setting::get(SettingKey::WaMonthlyCap);
    }

    public function remaining(): int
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
