<?php

namespace App\Observers;

use App\Enums\WaEventType;
use App\Events\DailyInputChanged;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\SubmissionPeriod;
use App\Services\WaNotificationService;
use Carbon\Carbon;

class DailyInputObserver
{
    public function saved(DailyInput $dailyInput): void
    {
        DailyInputChanged::dispatch($dailyInput);
        $this->nudgeIfMonthComplete($dailyInput);
    }

    public function deleted(DailyInput $dailyInput): void
    {
        DailyInputChanged::dispatch($dailyInput);
    }

    private function nudgeIfMonthComplete(DailyInput $dailyInput): void
    {
        $mapping = $dailyInput->mapping()->withoutGlobalScope(MappingUnitScope::class)
            ->with('bookIndicator.book')
            ->first();

        if (! $mapping) {
            return;
        }

        $unitId = $mapping->unit_id;
        $date = Carbon::parse($dailyInput->input_date);
        $month = $date->month;
        $year = $date->year;

        $period = SubmissionPeriod::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->whereNull('auto_reminded_at')
            ->first();

        if (! $period) {
            return;
        }

        $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->where('is_active', true)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->pluck('id');

        if ($mappingIds->isEmpty()) {
            return;
        }

        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $startOfNextMonth = $startOfMonth->copy()->addMonth();
        $daysInMonth = $startOfMonth->daysInMonth;

        $filledDays = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingIds)
            ->where('input_date', '>=', $startOfMonth)
            ->where('input_date', '<', $startOfNextMonth)
            ->select('input_date')
            ->groupBy('input_date')
            ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$mappingIds->count()])
            ->count();

        if ($filledDays < $daysInMonth) {
            return;
        }

        $period->update(['auto_reminded_at' => now()]);

        $unit = $period->unit()->with('picUser')->first();
        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::SubmissionComplete,
            $unit,
            [
                'unit_name' => $unit->name,
                'pic_name' => $unit->picUser?->name ?? '-',
                'month_year' => $startOfMonth->translatedFormat('F Y'),
            ],
        );
    }
}
