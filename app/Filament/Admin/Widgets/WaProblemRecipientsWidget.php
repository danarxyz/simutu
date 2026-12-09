<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Concerns\AdminOnlyWidget;
use App\Models\WaSendLog;
use Filament\Widgets\Widget;

class WaProblemRecipientsWidget extends Widget
{
    use AdminOnlyWidget;

    protected string $view = 'filament.admin.widgets.wa-problem-recipients';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $threshold = (int) config('wa.problem_recipient_threshold', 3);

        $rows = WaSendLog::query()
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('MAX(recipient_name) as recipient_name, recipient_phone, COUNT(*) as failures, MAX(created_at) as last_failed, MAX(error_message) as error_message')
            ->groupBy('recipient_phone')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->orderByDesc('failures')
            ->limit(10)
            ->get();

        return ['rows' => $rows];
    }
}
