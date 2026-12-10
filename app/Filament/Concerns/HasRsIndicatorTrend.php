<?php

namespace App\Filament\Concerns;

use App\Services\LaporanService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Tren satu indikator pada Laporan RS. Indikator yang bisa dipilih hanya yang
 * sudah ada di tabel laporan yang sedang tampil.
 */
trait HasRsIndicatorTrend
{
    #[Url(as: 'tren')]
    public int|string|null $trendMappingId = null;

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function trendSeries(): ?array
    {
        $rows = $this->tableData;
        if ($rows === []) {
            return null;
        }

        $pilihan = [];
        foreach ($rows as $row) {
            $pilihan[(int) substr((string) $row['kode'], 4)] = (string) $row['judul'];
        }

        $dipilih = isset($pilihan[(int) $this->trendMappingId]) ? (int) $this->trendMappingId : (int) array_key_first($pilihan);
        $tahun = (int) ($this->appliedFilters['tahun'] ?? date('Y'));

        $series = app(LaporanService::class)->trendIndikatorRs($dipilih, $tahun);
        $series['mapping_id'] = $dipilih;
        $series['pilihan'] = $pilihan;

        return $series;
    }
}
