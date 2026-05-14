<?php

namespace App\Observers;

use App\Models\IndicatorUnitMapping;
use Illuminate\Support\Facades\Cache;

class IndicatorUnitMappingObserver
{
    public function saved(IndicatorUnitMapping $mapping): void
    {
        $this->flushFiguraCache($mapping->unit_id);
    }

    public function deleted(IndicatorUnitMapping $mapping): void
    {
        $this->flushFiguraCache($mapping->unit_id);
    }

    private function flushFiguraCache(int $unitId): void
    {
        Cache::tags(["figura-rows-{$unitId}"])->flush();
    }
}
