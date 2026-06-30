<?php

namespace App\Services\Calculations;

use App\Enums\TargetType;
use App\Services\Contracts\CalculationStrategy;
use Illuminate\Support\Collection;

class RateCalculation implements CalculationStrategy
{
    public function calculate(Collection $inputs): float
    {
        // ADR-011: N=0,D=0 = tidak ada pasien, dikecualikan dari kalkulasi
        $valid = $inputs->filter(fn ($row) => $row->denominator_value > 0);

        $totalD = (float) $valid->sum('denominator_value');

        if ($totalD == 0.0) {
            return 0.0;
        }

        $totalN = (float) $valid->sum('numerator_value');

        return round($totalN / $totalD * 100, 2);
    }

    public function isAchieved(float $result, float $target, TargetType $targetType): bool
    {
        return $targetType->isAchieved($result, $target);
    }
}
