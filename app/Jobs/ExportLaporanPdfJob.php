<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\LaporanService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

class ExportLaporanPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private int $userId,
        private string $type,         // 'unit' | 'rs'
        private array $filters,       // [unit_id?, tampilan_periode, dinamis, tahun]
        private string $layerFilter = 'nasional',
        private ?int $signerId = null,
    ) {
        $this->onQueue('exports');
    }

    public function handle(LaporanService $laporanService): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $signer = $this->signerId ? User::find($this->signerId) : null;

        [$columns, $tableData, $periodeLabel] = $this->buildData($laporanService);

        $view = $this->type === 'unit'
            ? 'exports.laporan-unit-pdf'
            : 'exports.laporan-rs-pdf';

        $unitName = null;
        if ($this->type === 'unit' && isset($this->filters['unit_id'])) {
            $unitName = \App\Models\Unit::find($this->filters['unit_id'])?->name;
        }

        $tmpPath = storage_path('app/private/exports/tmp_' . uniqid() . '.pdf');
        @mkdir(dirname($tmpPath), 0755, true);

        Pdf::view($view, [
            'columns'     => $columns,
            'tableData'   => $tableData,
            'periodeLabel' => $periodeLabel,
            'tahun'       => $this->filters['tahun'] ?? date('Y'),
            'unitName'    => $unitName,
            'signer'      => $signer,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])
            ->format('a4')
            ->landscape()
            ->save($tmpPath);

        $filename = sprintf(
            'laporan-%s-%s-%s.pdf',
            $this->type,
            $this->filters['tampilan_periode'],
            now()->format('YmdHis'),
        );

        $path = 'exports/' . $filename;
        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        $url = route('export.download', ['path' => $path, 'expires' => now()->addMinutes(30)->timestamp]);

        Notification::make()
            ->title('Export PDF Selesai')
            ->body('File laporan PDF siap diunduh. Link berlaku 30 menit.')
            ->success()
            ->actions([
                NotificationAction::make('download')
                    ->label('Unduh PDF')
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
        $monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

        $columns = match ($periodeType) {
            'bulanan'  => [$allMonths[max(0, $val - 1)]],
            'triwulan' => array_slice($allMonths, ($val - 1) * 3, 3),
            'semester' => array_slice($allMonths, ($val - 1) * 6, 6),
            'tahunan'  => $allMonths,
            default    => [],
        };

        $periodeLabel = match ($periodeType) {
            'bulanan'  => $monthNames[$val] . ' ' . $tahun,
            'triwulan' => 'Triwulan ' . $val . ' ' . $tahun,
            'semester' => 'Semester ' . $val . ' ' . $tahun,
            'tahunan'  => 'Tahun ' . $tahun,
            default    => '',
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

        return [$columns, $tableData, $periodeLabel];
    }
}
