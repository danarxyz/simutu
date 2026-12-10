<?php

namespace App\Filament\Concerns;

use App\Services\LaporanService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Tren satu indikator pada Laporan Unit (panel admin dan unit). Indikator yang
 * bisa dipilih hanya yang sudah ada di tabel laporan, jadi hak akses tetap
 * mengikuti unit yang sedang ditampilkan.
 */
trait HasIndicatorTrend
{
    #[Url(as: 'tren')]
    public int|string|null $trendMappingId = null;

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function trendSeries(): ?array
    {
        if ($this->tableData === []) {
            return null;
        }

        $ids = array_map('intval', array_column($this->tableData, 'mapping_id'));
        $dipilih = in_array((int) $this->trendMappingId, $ids, true) ? (int) $this->trendMappingId : $ids[0];
        $tahun = (int) ($this->appliedFilters['tahun'] ?? date('Y'));

        $series = app(LaporanService::class)->trendIndikatorUnit($dipilih, $tahun);
        $series['mapping_id'] = $dipilih;
        $series['pilihan'] = collect($this->tableData)
            ->mapWithKeys(fn (array $row): array => [(int) $row['mapping_id'] => (string) $row['judul']])
            ->all();

        return $series;
    }
}
