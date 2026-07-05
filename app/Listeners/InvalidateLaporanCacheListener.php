<?php

namespace App\Listeners;

use App\Events\DailyInputChanged;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use Illuminate\Support\Facades\Cache;

class InvalidateLaporanCacheListener
{
    public function handle(DailyInputChanged $event): void
    {
        $input = $event->dailyInput;
        $mappingId = $input->mapping_id;
        $tahun = $input->input_date->year;
        $bulan = $input->input_date->month;
        $triwulan = (int) ceil($bulan / 3);
        $appKey = config('app.name', 'simutu');

        // Bypass UnitScope — listener berjalan di luar request user context
        $mapping = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with('bookIndicator')
            ->find($mappingId);

        if (! $mapping) {
            return;
        }

        $unitId = $mapping->unit_id;
        $bookId = $mapping->bookIndicator?->book_id;

        Cache::forget("{$appKey}:capaian:{$mappingId}:{$tahun}:{$bulan}");
        Cache::forget("{$appKey}:capaian:unit:{$unitId}:{$tahun}:{$bulan}");
        Cache::forget("{$appKey}:capaian:triwulan:{$mappingId}:{$tahun}:{$triwulan}");
        Cache::forget("{$appKey}:mapping:snapshot:{$mappingId}");
        Cache::forget("monitoring:progress:{$unitId}:{$tahun}:{$bulan}");
        Cache::forget("monitoring:progress:count:{$unitId}:{$tahun}:{$bulan}");
        Cache::forget("monitoring:progress:detail:{$unitId}:{$tahun}:{$bulan}");

        if ($bookId) {
            Cache::forget("{$appKey}:capaian:rs:{$bookId}:{$tahun}:{$bulan}");
        }
    }
}
