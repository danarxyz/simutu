<?php

declare(strict_types=1);

namespace App\Services\Wa;

use Illuminate\Support\Facades\Redis;

class WaCircuitBreaker
{
    public function isOpen(): bool
    {
        return $this->state() === 'open';
    }

    public function state(): string
    {
        return Redis::get('wa:breaker:state') ?? 'closed';
    }

    public function open(string $reason): void
    {
        if ($this->isOpen()) {
            return;
        }
        Redis::set('wa:breaker:state', 'open');
        Redis::set('wa:breaker:opened_at', now()->timestamp);
        Redis::set('wa:breaker:reason', $reason);
    }

    public function close(): void
    {
        Redis::set('wa:breaker:state', 'closed');
        Redis::del('wa:breaker:opened_at', 'wa:breaker:reason');
        Redis::set('wa:breaker:consecutive_failures', 0);
        Redis::set('wa:breaker:held_count', 0);
    }

    public function recordFailure(): void
    {
        $n = (int) Redis::incr('wa:breaker:consecutive_failures');
        if ($n >= (int) config('wa.breaker.failure_threshold', 3)) {
            $this->open("consecutive_failures:{$n}");
        }
    }

    public function recordSuccess(): void
    {
        Redis::set('wa:breaker:consecutive_failures', 0);
    }

    public function incrementHeld(): void
    {
        Redis::incr('wa:breaker:held_count');
    }

    public function heldCount(): int
    {
        return (int) (Redis::get('wa:breaker:held_count') ?? 0);
    }

    public function openedAt(): ?int
    {
        $ts = Redis::get('wa:breaker:opened_at');

        return $ts ? (int) $ts : null;
    }

    public function reason(): ?string
    {
        return Redis::get('wa:breaker:reason');
    }
}
