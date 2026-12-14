<?php

namespace App\Listeners;

use App\Events\BookIndicatorSnapshotChanged;
use App\Events\DailyInputChanged;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use Illuminate\Support\Facades\Cache;

class InvalidateLaporanCacheListener
{
    /**
     * Definisi ukur berubah berlaku untuk setahun buku, bukan satu bulan.
     *
     * Namanya sengaja tidak diawali "handle": penemuan otomatis listener akan
     * mendaftarkannya untuk kedua kali di samping AppServiceProvider.
     */
    public function onSnapshotChanged(BookIndicatorSnapshotChanged $event): void
    {
        $bookIndicator = $event->bookIndicator;
        $tahun = $bookIndicator->book?->year;

        if ($tahun === null) {
            return;
        }

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('book_indicator_id', $bookIndicator->id)
            ->get(['id', 'unit_id']);
        $appKey = config('app.name', 'simutu');

        foreach ($mappings as $mapping) {
            Cache::forget("{$appKey}:mapping:snapshot:{$mapping->id}");

            foreach (range(1, 12) as $bulan) {
                Cache::forget("{$appKey}:capaian:{$mapping->id}:{$tahun}:{$bulan}");
                Cache::forget("{$appKey}:capaian:unit:{$mapping->unit_id}:{$tahun}:{$bulan}");
            }

            foreach (range(1, 4) as $triwulan) {
                Cache::forget("{$appKey}:capaian:triwulan:{$mapping->id}:{$tahun}:{$triwulan}");
            }

            Cache::tags(["figura-rows-{$mapping->unit_id}"])->flush();
        }

        foreach (range(1, 12) as $bulan) {
            Cache::forget("{$appKey}:capaian:rs:{$bookIndicator->book_id}:{$tahun}:{$bulan}");
        }
    }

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
