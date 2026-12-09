<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Concerns\AdminOnlyWidget;
use App\Services\Wa\WaHealthService;
use Filament\Widgets\ChartWidget;

class WaTrafficChartWidget extends ChartWidget
{
    use AdminOnlyWidget;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '160px';

    protected ?string $pollingInterval = '30s';

    public function getHeading(): ?string
    {
        return 'Lalu lintas WA — 24 jam terakhir';
    }

    protected function getData(): array
    {
        $b = app(WaHealthService::class)->hourlyBuckets(24);

        return [
            'datasets' => [
                [
                    'label' => 'Terkirim',
                    'data' => $b['sent'],
                    'backgroundColor' => 'rgba(34,197,94,0.5)',
                    'borderColor' => 'rgb(34,197,94)',
                    'borderWidth' => 1,
                ],
                [
                    'label' => 'Gagal',
                    'data' => $b['failed'],
                    'backgroundColor' => 'rgba(239,68,68,0.65)',
                    'borderColor' => 'rgb(239,68,68)',
                    'borderWidth' => 1,
                ],
            ],
            'labels' => $b['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['stacked' => true],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
            'plugins' => ['legend' => ['display' => false]],
            'maintainAspectRatio' => false,
        ];
    }
}
