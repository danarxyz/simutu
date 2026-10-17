<?php

namespace App\Services\Contracts;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use Illuminate\Support\Collection;

interface CalculationStrategy
{
    /**
     * Hitung capaian dari koleksi DailyInput sesuai satuan pengukur indikator.
     * Satuan berbasis rasio (persentase, permil, rasio, indeks) memakai
     * SUM(N)/SUM(D); satuan hitungan (jumlah kejadian, jumlah hari) memakai
     * SUM(N) saja karena hasil akhirnya bukan persentase.
     */
    public function calculate(Collection $inputs, SatuanPengukur $satuan = SatuanPengukur::Persentase): float;

    /**
     * Tentukan apakah capaian tercapai berdasarkan target dan jenis target.
     * maximize → result >= target, minimize → result <= target.
     */
    public function isAchieved(float $result, float $target, TargetType $targetType): bool;
}
