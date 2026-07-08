<?php

namespace App\Observers;

use App\Models\IndicatorUnitMapping;
use App\Services\SubmissionPeriodService;
use Illuminate\Support\Facades\Cache;

class IndicatorUnitMappingObserver
{
    public function saved(IndicatorUnitMapping $mapping): void
    {
        $this->flushFiguraCache($mapping->unit_id);
        $this->ensureSubmissionPeriod($mapping);
    }

    public function deleted(IndicatorUnitMapping $mapping): void
    {
        $this->flushFiguraCache($mapping->unit_id);
    }

    private function flushFiguraCache(int $unitId): void
    {
        Cache::tags(["figura-rows-{$unitId}"])->flush();
    }

    /**
     * Closes the ~24h gap where a unit is mapped but has no current-month period
     * until the next daily SyncSubmissionPeriods tick. The job remains as a safety
     * net for month rollover and mappings created outside Eloquent (seeders/raw SQL).
     */
    private function ensureSubmissionPeriod(IndicatorUnitMapping $mapping): void
    {
        $mapping->loadMissing('unit');

        if (! $mapping->unit) {
            return;
        }

        app(SubmissionPeriodService::class)->ensureForUnit($mapping->unit);
    }
}
