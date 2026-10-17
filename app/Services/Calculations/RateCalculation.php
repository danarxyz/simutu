<?php

namespace App\Services\Calculations;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Services\Contracts\CalculationStrategy;
use Illuminate\Support\Collection;

class RateCalculation implements CalculationStrategy
{
    public function calculate(Collection $inputs, SatuanPengukur $satuan = SatuanPengukur::Persentase): float
    {
        if ($satuan->isAbsolute()) {
            // Hasil akhir berupa hitungan: jumlahkan kejadian/hari apa adanya.
            // Baris tanpa kejadian tetap ikut karena 0 kejadian adalah hasil,
            // bukan "tidak ada data".
            return round((float) $inputs->sum('numerator_value'), 2);
        }

        // ADR-011: N=0,D=0 = tidak ada pasien, dikecualikan dari kalkulasi
        $valid = $inputs->filter(fn ($row) => $row->denominator_value !== null && $row->denominator_value > 0);

        $totalD = (float) $valid->sum('denominator_value');

        if ($totalD == 0.0) {
            return 0.0;
        }

        $totalN = (float) $valid->sum('numerator_value');

        return round($totalN / $totalD * $satuan->multiplier(), 2);
    }

    public function isAchieved(float $result, float $target, TargetType $targetType): bool
    {
        return $targetType->isAchieved($result, $target);
    }
}
