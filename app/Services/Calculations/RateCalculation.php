<?php

namespace App\Services\Calculations;

use App\Exceptions\DenominatorZeroException;
use App\Services\Contracts\CalculationStrategy;
use Illuminate\Support\Collection;

/**
 * v1 strategy: capaian = SUM(N) / SUM(D) * 100.
 * Inputs sudah difilter denominator > 0 sebelum dipanggil (ADR-011).
 */
class RateCalculation implements CalculationStrategy
{
    public function calculate(Collection $inputs): float
    {
        $totalD = (float) $inputs->sum('denominator_value');

        if ($totalD == 0.0) {
            throw new DenominatorZeroException();
        }

        $totalN = (float) $inputs->sum('numerator_value');

        return $totalN / $totalD * 100;
    }

    public function isAchieved(float $result, float $target, string $targetType): bool
    {
        return $targetType === 'maximize' ? $result >= $target : $result <= $target;
    }
}
