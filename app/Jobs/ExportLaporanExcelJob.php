<?php

namespace App\Jobs;

use App\Exports\LaporanRsExport;
use App\Exports\LaporanUnitExport;
use App\Models\User;
use App\Services\LaporanService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExportLaporanExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private int $userId,
        private string $type,         // 'unit' | 'rs'
        private array $filters,       // [unit_id?, tampilan_periode, dinamis, tahun]
        private string $layerFilter = 'nasional',
    ) {
        $this->onQueue('exports');
    }

    public function handle(LaporanService $laporanService): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        [$columns, $tableData] = $this->buildData($laporanService);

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
            ->body('File laporan siap diunduh. Link berlaku 30 menit.')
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
        $val = (int) ($this->filters['dinamis'] ?? 1);
        $tahun = (int) ($this->filters['tahun'] ?? date('Y'));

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
            ? $laporanService->buildUnitData((int) $this->filters['unit_id'], $tahun, $monthsToFetch)
            : $laporanService->buildRsData($tahun, $monthsToFetch, $this->layerFilter);

        return [$columns, $tableData];
    }
}
