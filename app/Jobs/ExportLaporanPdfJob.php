<?php

namespace App\Jobs;

use App\Models\Export;
use App\Models\User;
use App\Services\LaporanService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\Facades\Pdf;

#[Tries(3)]
#[FailOnTimeout]
class ExportLaporanPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct(
        private int $userId,
        private int $exportId,
        private string $type,
        private array $filters,
        private string $layerFilter = 'nasional',
        private ?int $signerId = null,
    ) {
        $this->onQueue('exports');
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(LaporanService $laporanService): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $signer = $this->signerId ? User::find($this->signerId) : null;

        [$columns, $tableData] = $this->type === 'unit'
            ? $laporanService->buildUnitData($this->filters)
            : $laporanService->buildRsData($this->filters, $this->layerFilter);

        $periodeLabel = $this->buildPeriodeLabel();
        $periodeType  = $this->filters['tampilan_periode'] ?? 'bulanan';
        $hasCharts    = $periodeType !== 'bulanan'; // still used by blade for section 2/3 visibility

        $view = $this->type === 'unit'
            ? 'exports.laporan-unit-pdf'
            : 'exports.laporan-rs-pdf';

        $unitName = null;
        if ($this->type === 'unit' && isset($this->filters['unit_id'])) {
            $unitName = \App\Models\Unit::find($this->filters['unit_id'])?->name;
        }

        $gotenbergConfig = config('laravel-pdf.gotenberg');
        $driver = new GotenbergDriver($gotenbergConfig);

        $tmpPath = storage_path('app/private/exports/tmp_' . uniqid() . '.pdf');
        @mkdir(dirname($tmpPath), 0755, true);

        Pdf::view($view, [
            'columns'           => $columns,
            'tableData'         => $tableData,
            'periodeLabel'      => $periodeLabel,
            'periodeHeaderData' => $this->buildPeriodeHeaderData(),
            'periodeType'       => $periodeType,
            'dinamis'           => (int) ($this->filters['dinamis'] ?? 1),
            'tahun'             => $this->filters['tahun'] ?? date('Y'),
            'unitName'          => $unitName,
            'signer'            => $signer,
            'generatedAt'       => now()->format('d/m/Y H:i'),
            'hasCharts'         => $hasCharts,
        ])
            ->setDriver($driver)
            ->format('a4')
            ->landscape()
            ->save($tmpPath);

        $filename = sprintf(
            'laporan-%s-%s-%s.pdf',
            $this->type,
            $periodeType,
            now()->format('YmdHis'),
        );

        $path = 'exports/' . $filename;
        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        Export::where('id', $this->exportId)->update([
            'status'     => 'ready',
            'file_path'  => $path,
            'expires_at' => now()->addDays(30),
        ]);

        Notification::make()
            ->title('Export PDF Selesai')
            ->body('File laporan PDF siap diunduh di Export History.')
            ->success()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url($panelPath)),
            ])
            ->sendToDatabase($user);
    }

    public function failed(?\Throwable $exception): void
    {
        Export::where('id', $this->exportId)->update(['status' => 'failed']);

        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        Notification::make()
            ->title('Export PDF Gagal')
            ->body('File tidak berhasil diproses. Silakan coba export ulang.')
            ->danger()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url($panelPath)),
            ])
            ->sendToDatabase($user);
    }

    private function buildPeriodeHeaderData(): array
    {
        $periodeType = $this->filters['tampilan_periode'];
        $val         = (int) ($this->filters['dinamis'] ?? 1);
        $tahun       = (int) ($this->filters['tahun'] ?? date('Y'));

        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return match ($periodeType) {
            'bulanan'  => [['label' => 'BULAN', 'value' => $bulan[$val]], ['label' => 'TAHUN', 'value' => $tahun]],
            'triwulan' => [['label' => 'TRIWULAN', 'value' => $roman[$val]], ['label' => 'TAHUN', 'value' => $tahun]],
            'semester' => [['label' => 'SEMESTER', 'value' => $roman[$val]], ['label' => 'TAHUN', 'value' => $tahun]],
            'tahunan'  => [['label' => 'TAHUN', 'value' => $tahun]],
            default    => [],
        };
    }

    private function buildPeriodeLabel(): string
    {
        $tahun = (int) ($this->filters['tahun'] ?? date('Y'));

        return $this->buildBulanDisplay() . ' ' . $tahun;
    }

    private function buildBulanDisplay(): string
    {
        $periodeType = $this->filters['tampilan_periode'];
        $val         = (int) ($this->filters['dinamis'] ?? 1);

        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return match ($periodeType) {
            'bulanan'  => $bulan[$val],
            'triwulan' => 'Triwulan ' . $roman[$val],
            'semester' => 'Semester ' . $roman[$val],
            'tahunan'  => 'Tahunan',
            default    => '',
        };
    }
}
