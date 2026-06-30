<?php

declare(strict_types=1);

namespace App\Services\Wa;

use Illuminate\Support\Facades\Redis;

class WaMetrics
{
    private const BUCKET_TTL = 90000; // ~25 jam

    public static function recordSent(): void
    {
        $h = now()->format('YmdH');
        self::bump("wa:stats:sent:{$h}", self::BUCKET_TTL);
        Redis::set('wa:last_success_at', now()->timestamp);
    }

    public static function recordFailed(): void
    {
        $h = now()->format('YmdH');
        self::bump("wa:stats:failed:{$h}", self::BUCKET_TTL);
    }

    public static function hourlyBuckets(int $hours = 24): array
    {
        $labels = $sentKeys = $failedKeys = [];
        for ($i = $hours - 1; $i >= 0; $i--) {
            $t            = now()->subHours($i);
            $labels[]     = $t->format('H:00');
            $sentKeys[]   = 'wa:stats:sent:' . $t->format('YmdH');
            $failedKeys[] = 'wa:stats:failed:' . $t->format('YmdH');
        }

        return [
            'labels' => $labels,
            'sent'   => array_map('intval', Redis::mget($sentKeys)),
            'failed' => array_map('intval', Redis::mget($failedKeys)),
        ];
    }

    private static function bump(string $key, int $ttl): void
    {
        Redis::incr($key);
        Redis::expire($key, $ttl);
    }
}
