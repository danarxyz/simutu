<?php

namespace App\Services\Contracts;

use App\Enums\TargetType;
use Illuminate\Support\Collection;

interface CalculationStrategy
{
    /**
     * Hitung capaian dari koleksi DailyInput yang sudah difilter (denominator > 0).
     * Throw DenominatorZeroException jika tidak ada data valid.
     */
    public function calculate(Collection $inputs): float;

    /**
     * Tentukan apakah capaian tercapai berdasarkan target dan jenis target.
     * maximize → result >= target, minimize → result <= target.
     */
    public function isAchieved(float $result, float $target, TargetType $targetType): bool;
}
