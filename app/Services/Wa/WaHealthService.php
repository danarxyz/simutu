<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Services\WaQuotaService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;

class WaHealthService
{
    public function __construct(
        private readonly WaCircuitBreaker $breaker,
        private readonly WaQuotaService $quota,
    ) {}

    public function tiles(): array
    {
        return [
            $this->deviceTile(),
            $this->breakerTile(),
            $this->failureRateTile(),
            $this->dailyQuotaTile(),
            $this->monthlyQuotaTile(),
            $this->lastSuccessTile(),
        ];
    }

    public function overallLevel(array $tiles): string
    {
        $levels = array_column($tiles, 'level');
        if (in_array('danger', $levels, true)) {
            return 'danger';
        }
        if (in_array('warn', $levels, true)) {
            return 'warn';
        }

        return 'ok';
    }

    public function isDeviceAlive(): bool
    {
        $ts = (int) (Redis::get('wa:device:last_seen_at') ?? 0);

        return $ts > 0 && (now()->timestamp - $ts) <= (int) config('wa.device.heartbeat_ttl', 90);
    }

    public function hourlyBuckets(int $hours = 24): array
    {
        return WaMetrics::hourlyBuckets($hours);
    }

    private function deviceTile(): array
    {
        $alive = $this->isDeviceAlive();
        $ts    = (int) (Redis::get('wa:device:last_seen_at') ?? 0);

        return [
            'key'   => 'device',
            'label' => 'Device Fonnte',
            'icon'  => $alive ? 'heroicon-o-signal' : 'heroicon-o-signal-slash',
            'value' => $alive ? 'Terhubung' : 'Putus',
            'sub'   => $ts ? Carbon::createFromTimestamp($ts)->diffForHumans() : 'belum ada heartbeat',
            'level' => $alive ? 'ok' : 'danger',
        ];
    }

    private function breakerTile(): array
    {
        $state = $this->breaker->state();
        $held  = $this->breaker->heldCount();
        $ts    = $this->breaker->openedAt();

        $sub = match ($state) {
            'open'  => "{$held} tertahan · " . ($ts ? Carbon::createFromTimestamp($ts)->diffForHumans() : ''),
            default => 'normal',
        };

        return [
            'key'   => 'breaker',
            'label' => 'Circuit breaker',
            'icon'  => $state === 'closed' ? 'heroicon-o-shield-check' : 'heroicon-o-shield-exclamation',
            'value' => match ($state) { 'open' => 'Open', default => 'Closed' },
            'sub'   => $sub,
            'level' => $state === 'open' ? 'danger' : 'ok',
        ];
    }

    private function failureRateTile(): array
    {
        $b      = WaMetrics::hourlyBuckets(24);
        $sent   = array_sum($b['sent']);
        $failed = array_sum($b['failed']);
        $total  = $sent + $failed;
        $rate   = $total > 0 ? (int) round($failed / $total * 100) : 0;

        $warn   = (int) config('wa.failure_rate.warn', 5);
        $danger = (int) config('wa.failure_rate.danger', 10);
        $level  = $total === 0 ? 'neutral'
            : ($rate >= $danger ? 'danger' : ($rate >= $warn ? 'warn' : 'ok'));

        return [
            'key'   => 'failure_rate',
            'label' => 'Failure rate 24j',
            'icon'  => 'heroicon-o-chart-bar',
            'value' => $total > 0 ? "{$rate}%" : '—',
            'sub'   => "{$failed}/{$total} pesan",
            'level' => $level,
        ];
    }

    private function dailyQuotaTile(): array
    {
        $used = $this->quota->usedToday();
        $cap  = $this->quota->dailyCap();
        $pct  = $cap > 0 ? (int) round($used / $cap * 100) : 0;

        return [
            'key'   => 'daily_quota',
            'label' => 'Kuota harian',
            'icon'  => 'heroicon-o-chart-pie',
            'value' => "{$pct}%",
            'sub'   => "{$used}/{$cap}",
            'level' => $pct >= 95 ? 'danger' : ($pct >= 80 ? 'warn' : 'ok'),
        ];
    }

    private function monthlyQuotaTile(): array
    {
        $used        = $this->quota->used();
        $cap         = $this->quota->cap();
        $pct         = $cap > 0 ? (int) round($used / $cap * 100) : 0;
        $expectedPct = (int) round(now()->day / now()->daysInMonth * 100);
        $aheadOfPace = $pct > $expectedPct + 10;
        $daysLeft    = now()->daysInMonth - now()->day;

        return [
            'key'   => 'monthly_quota',
            'label' => 'Kuota bulanan',
            'icon'  => 'heroicon-o-calendar',
            'value' => "{$used}/{$cap}",
            'sub'   => $aheadOfPace ? 'di atas pace' : "on track · {$daysLeft} hari lagi",
            'level' => $pct >= 95 ? 'danger' : (($pct >= 85 || $aheadOfPace) ? 'warn' : 'ok'),
        ];
    }

    private function lastSuccessTile(): array
    {
        $ts = (int) (Redis::get('wa:last_success_at') ?? 0);

        if ($ts === 0) {
            return [
                'key' => 'heartbeat', 'label' => 'Kirim sukses terakhir',
                'icon' => 'heroicon-o-heart', 'value' => '—', 'sub' => 'belum ada', 'level' => 'neutral',
            ];
        }

        $ageMin = now()->diffInMinutes(Carbon::createFromTimestamp($ts));

        return [
            'key'   => 'heartbeat',
            'label' => 'Kirim sukses terakhir',
            'icon'  => 'heroicon-o-heart',
            'value' => Carbon::createFromTimestamp($ts)->diffForHumans(null, true),
            'sub'   => 'lalu',
            'level' => $ageMin > (int) config('wa.heartbeat_stale_minutes', 720) ? 'warn' : 'ok',
        ];
    }
}
