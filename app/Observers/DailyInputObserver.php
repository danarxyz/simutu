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
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Berjalan setelah transaksi di-commit. Input Harian menyimpan di dalam
 * DB::transaction (lock baris + cek updated_at); tanpa ini kegagalan Redis atau
 * antrian WA di sini ikut membatalkan input operator, dan Cache::forget
 * terjadi sebelum commit sehingga pembaca serentak bisa menyimpan ulang capaian
 * lama ke cache.
 */
class DailyInputObserver implements ShouldHandleEventsAfterCommit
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

        // Pengingat ini pelengkap; gagalnya antrian WA tidak boleh membuat
        // operator melihat galat setelah inputnya tersimpan. Penandanya dibuka
        // lagi supaya input berikutnya mencoba mengirim ulang.
        try {
            app(WaNotificationService::class)->dispatchForUnit(
                WaEventType::SubmissionComplete,
                $unit,
                [
                    'unit_name' => $unit->name,
                    'pic_name' => $unit->picUser?->name ?? '-',
                    'month_year' => $startOfMonth->translatedFormat('F Y'),
                ],
            );
        } catch (\Throwable $e) {
            $period->update(['auto_reminded_at' => null]);
            report($e);
        }
    }
}
