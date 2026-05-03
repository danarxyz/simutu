<?php

namespace App\Jobs;

use App\Exports\LaporanRsExport;
use App\Exports\LaporanUnitExport;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\User;
use App\Services\LaporanService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ExportLaporanExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private int $userId,
        private string $type,         // 'unit' | 'rs'
        private array $filters,       // [unit_id?, tampilan_periode, dinamis, tahun]
        private string $layerFilter = 'nasional', // for 'rs' type
    ) {
        $this->onQueue('exports');
    }

    public function handle(LaporanService $laporanService): void
    {
        $user = User::find($this->userId);
        if (!$user) return;

        [$columns, $tableData] = DB::transaction(function () use ($laporanService) {
            return $this->buildData($laporanService);
        });

        $filename = sprintf(
            'laporan-%s-%s-%s.xlsx',
            $this->type,
            $this->filters['tampilan_periode'],
            now()->format('YmdHis'),
        );

        $path = 'exports/' . $filename;

        $export = $this->type === 'unit'
            ? new LaporanUnitExport($columns, $tableData)
            : new LaporanRsExport($columns, $tableData);

        $export->store($path, 'local');

        $url = route('export.download', ['path' => $path, 'expires' => now()->addMinutes(30)->timestamp]);

        Notification::make()
            ->title('Export Excel Selesai')
            ->body("File laporan siap diunduh. Link berlaku 5 menit.")
            ->success()
            ->actions([
                NotificationAction::make('download')
                    ->label('Unduh File')
                    ->url($url)
                    ->openUrlInNewTab(),
            ])
            ->sendToDatabase($user);
    }

    private function buildData(LaporanService $laporanService): array
    {
        $periodeType = $this->filters['tampilan_periode'];
        $val = (int)($this->filters['dinamis'] ?? 1);
        $tahun = (int)($this->filters['tahun'] ?? date('Y'));

        $allMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        $columns = match ($periodeType) {
            'bulanan'  => [$allMonths[max(0, $val - 1)]],
            'triwulan' => array_slice($allMonths, ($val - 1) * 3, 3),
            'semester' => array_slice($allMonths, ($val - 1) * 6, 6),
            'tahunan'  => $allMonths,
            default    => [],
        };

        $monthsToFetch = match ($periodeType) {
            'bulanan'  => [$val],
            'triwulan' => [($val - 1) * 3 + 1, ($val - 1) * 3 + 2, ($val - 1) * 3 + 3],
            'semester' => range(($val - 1) * 6 + 1, ($val - 1) * 6 + 6),
            'tahunan'  => range(1, 12),
            default    => [],
        };

        $tableData = $this->type === 'unit'
            ? $this->buildUnitData($laporanService, $tahun, $monthsToFetch)
            : $this->buildRsData($laporanService, $tahun, $monthsToFetch);

        return [$columns, $tableData];
    }

    private function buildUnitData(LaporanService $laporanService, int $tahun, array $monthsToFetch): array
    {
        $unitId = $this->filters['unit_id'];

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $tahun))
            ->with(['bookIndicator.indicator'])
            ->get();

        $tableData = [];

        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = $snapshot['target_type'] ?? 'maximize';
            $expectedFormat = $snapshot['expected_format'] ?? 'persentase';
            $symbol = $targetType === 'maximize' ? '≥' : '≤';

            $row = [
                'kode' => 'IND-' . str_pad($indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'target_label' => $target !== null ? $symbol . ' ' . $target . ($expectedFormat === 'persentase' ? '%' : '') : '-',
                'target_value' => $target,
                'target_type' => $targetType,
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
            ];

            foreach ($monthsToFetch as $m) {
                $capaian = $laporanService->getCapaianBulanan($mapping->id, $tahun, $m);
                $row['data_bulanan'][$m] = $capaian;
                $row['total_n'] += $capaian['total_n'];
                $row['total_d'] += $capaian['total_d'];
            }

            if ($row['total_d'] > 0) {
                $row['akumulasi_capaian'] = round(($row['total_n'] / $row['total_d']) * 100, 2);
                $isAchieved = $targetType === 'maximize'
                    ? $row['akumulasi_capaian'] >= $target
                    : $row['akumulasi_capaian'] <= $target;
                $row['akumulasi_status'] = $isAchieved ? 'Tercapai' : 'Tidak Tercapai';
            } else {
                $row['akumulasi_capaian'] = null;
                $row['akumulasi_status'] = null;
            }

            $tableData[] = $row;
        }

        return $tableData;
    }

    private function buildRsData(LaporanService $laporanService, int $tahun, array $monthsToFetch): array
    {
        $bookIndicators = BookIndicator::whereHas('book', fn ($q) => $q->where('year', $tahun))
            ->whereHas('indicator', fn ($q) => $q->where('layer', $this->layerFilter))
            ->with(['indicator', 'mappings.unit'])
            ->get();

        $tableData = [];

        foreach ($bookIndicators as $bi) {
            $indicator = $bi->indicator;
            $snapshot = $bi->snapshot_data ?? [];
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = $snapshot['target_type'] ?? 'maximize';
            $expectedFormat = $snapshot['expected_format'] ?? 'persentase';
            $symbol = $targetType === 'maximize' ? '≥' : '≤';

            $row = [
                'kode' => 'IND-' . str_pad($indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'kategori' => $indicator->layer,
                'target_label' => $target !== null ? $symbol . ' ' . $target . ($expectedFormat === 'persentase' ? '%' : '') : '-',
                'target_value' => $target,
                'target_type' => $targetType,
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
                'units' => [],
            ];

            foreach ($monthsToFetch as $m) {
                $row['data_bulanan'][$m] = ['total_n' => 0, 'total_d' => 0, 'capaian_persen' => null, 'status' => null];
            }

            foreach ($bi->mappings as $mapping) {
                $unitRow = ['unit_name' => $mapping->unit->name, 'data_bulanan' => [], 'total_n' => 0, 'total_d' => 0];

                foreach ($monthsToFetch as $m) {
                    $capaian = $laporanService->getCapaianBulanan($mapping->id, $tahun, $m);
                    $unitRow['data_bulanan'][$m] = $capaian;
                    $unitRow['total_n'] += $capaian['total_n'];
                    $unitRow['total_d'] += $capaian['total_d'];
                    $row['data_bulanan'][$m]['total_n'] += $capaian['total_n'];
                    $row['data_bulanan'][$m]['total_d'] += $capaian['total_d'];
                }

                if ($unitRow['total_d'] > 0) {
                    $unitRow['akumulasi_capaian'] = round(($unitRow['total_n'] / $unitRow['total_d']) * 100, 2);
                    $unitRow['akumulasi_status'] = ($targetType === 'maximize' ? $unitRow['akumulasi_capaian'] >= $target : $unitRow['akumulasi_capaian'] <= $target) ? 'Tercapai' : 'Tidak Tercapai';
                } else {
                    $unitRow['akumulasi_capaian'] = null;
                    $unitRow['akumulasi_status'] = null;
                }

                $row['units'][] = $unitRow;
            }

            foreach ($monthsToFetch as $m) {
                $n = $row['data_bulanan'][$m]['total_n'];
                $d = $row['data_bulanan'][$m]['total_d'];
                if ($d > 0) {
                    $p = round(($n / $d) * 100, 2);
                    $row['data_bulanan'][$m]['capaian_persen'] = $p;
                    $row['data_bulanan'][$m]['status'] = ($targetType === 'maximize' ? $p >= $target : $p <= $target) ? 'Tercapai' : 'Tidak Tercapai';
                }
                $row['total_n'] += $n;
                $row['total_d'] += $d;
            }

            if ($row['total_d'] > 0) {
                $row['akumulasi_capaian'] = round(($row['total_n'] / $row['total_d']) * 100, 2);
                $isAchieved = $targetType === 'maximize' ? $row['akumulasi_capaian'] >= $target : $row['akumulasi_capaian'] <= $target;
                $row['akumulasi_status'] = $isAchieved ? 'Tercapai' : 'Tidak Tercapai';
            } else {
                $row['akumulasi_capaian'] = null;
                $row['akumulasi_status'] = null;
            }

            $tableData[] = $row;
        }

        return $tableData;
    }
}
