<?php

declare(strict_types=1);

namespace App\Services\Wa;

class WaFailureClassifier
{
    private const PERMANENT = [
        'invalid', 'target invalid', 'no_phone_number', 'no_pic',
        'not_registered_wa', 'token invalid', 'input invalid',
        'url unreachable', 'insufficient quota', 'monthly_quota_exceeded',
    ];

    private const TRANSIENT = [
        'connection_error', 'disconnected device', 'rate_limit', 'timeout',
        'daily_quota_exceeded', 'recipient_daily_quota_exceeded',
    ];

    private const BREAKER = [
        'connection_error', 'disconnected device',
    ];

    public static function isRetryable(?string $reason): bool
    {
        $reason = strtolower(trim((string) $reason));
        if ($reason === '') {
            return false;
        }
        foreach (self::TRANSIENT as $t) {
            if (str_contains($reason, $t)) {
                return true;
            }
        }
        foreach (self::PERMANENT as $p) {
            if (str_contains($reason, $p)) {
                return false;
            }
        }

        return false;
    }

    public static function shouldTripBreaker(?string $reason): bool
    {
        $reason = strtolower(trim((string) $reason));
        foreach (self::BREAKER as $b) {
            if (str_contains($reason, $b)) {
                return true;
            }
        }

        return false;
    }
}
