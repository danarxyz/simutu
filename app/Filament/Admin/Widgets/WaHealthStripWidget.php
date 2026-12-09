<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Concerns\AdminOnlyWidget;
use App\Services\Wa\WaHealthService;
use Filament\Widgets\Widget;

class WaHealthStripWidget extends Widget
{
    use AdminOnlyWidget;

    protected string $view = 'filament.admin.widgets.wa-health-strip';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $service = app(WaHealthService::class);
        $tiles = $service->tiles();

        return ['tiles' => $tiles, 'overall' => $service->overallLevel($tiles)];
    }
}
