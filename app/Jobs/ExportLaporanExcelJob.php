<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Exports\LaporanRsExport;
use App\Exports\LaporanUnitExport;
use App\Models\Export;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\Carbon;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

#[Tries(3)]
#[FailOnTimeout]
class ExportLaporanExcelJob implements PreparesForDispatch, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public function __construct(
        private int $userId,
        private int $exportId,
        private string $type,
        private array $filters,
        private string $layerFilter = 'nasional',
    ) {
        $this->onQueue('exports');
    }

    public function prepareForDispatch(): bool
    {
        return Export::where('id', $this->exportId)->exists();
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['export', 'excel', "export:{$this->exportId}", "user:{$this->userId}"];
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

        [$columns, $tableData] = $this->type === 'unit'
            ? $laporanService->buildUnitData($this->filters)
            : $laporanService->buildRsData($this->filters, $this->layerFilter);

        $layerSlug = match ($this->layerFilter) {
            'prioritas_rs' => 'imprs',
            'prioritas_unit' => 'impunit',
            default => 'inm',
        };

        $meta = $this->buildMeta();

        $unitSlug = ($this->type === 'unit' && ! empty($meta['unit_name']))
            ? '-'.Str::slug($meta['unit_name'])
            : '';
        $typeSlug = $this->type === 'rs' ? $layerSlug : ('unit'.$unitSlug);

        $filename = sprintf(
            'laporan-%s-%s-%s.xlsx',
            $typeSlug,
            $this->buildPeriodSlug(),
            now()->format('YmdHis'),
        );

        $path = 'exports/'.$filename;

        $export = $this->type === 'unit'
            ? new LaporanUnitExport($columns, $tableData, $meta)
            : new LaporanRsExport($columns, $tableData, $meta);

        $export->store($path, 'local');

        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        Export::where('id', $this->exportId)->update([
            'status' => ExportStatus::Ready,
            'file_path' => $path,
            'expires_at' => now()->addDays(30),
        ]);

        Notification::make()
            ->title('Export Excel Selesai')
            ->body('File laporan siap diunduh di Export History.')
            ->success()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url($panelPath))
                    ->markAsRead(),
            ])
            ->sendToDatabase($user);
    }

    private function buildPeriodSlug(): string
    {
        $tahun = (int) ($this->filters['tahun'] ?? date('Y'));
        $type = $this->filters['tampilan_periode'] ?? 'bulanan';
        $val = (int) ($this->filters['dinamis'] ?? 1);

        $bulanSlug = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'ags', 'sep', 'okt', 'nov', 'des'];

        return match ($type) {
            'bulanan' => ($bulanSlug[$val - 1] ?? 'bln').'-'.$tahun,
            'triwulan' => 'tw'.$val.'-'.$tahun,
            'semester' => 'sem'.$val.'-'.$tahun,
            'tahunan' => (string) $tahun,
            default => $type.'-'.$tahun,
        };
    }

    private function buildMeta(): array
    {
        $tahun = (int) ($this->filters['tahun'] ?? date('Y'));
        $periodeType = $this->filters['tampilan_periode'] ?? 'bulanan';
        $val = (int) ($this->filters['dinamis'] ?? 1);

        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
        $periodeLabel = match ($periodeType) {
            'bulanan' => Carbon::create(2000, $val, 1)->locale('id')->translatedFormat('F').' '.$tahun,
            'triwulan' => 'Triwulan '.$roman[$val].' - Tahun '.$tahun,
            'semester' => 'Semester '.$roman[$val].' - Tahun '.$tahun,
            'tahunan' => 'Tahun '.$tahun,
            default => (string) $tahun,
        };

        $unitName = null;
        if ($this->type === 'unit' && isset($this->filters['unit_id'])) {
            $unitName = Unit::find($this->filters['unit_id'])?->name;
        }

        return ['periode_label' => $periodeLabel, 'unit_name' => $unitName, 'layer' => $this->layerFilter];
    }

    public function failed(?\Throwable $exception): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        Notification::make()
            ->title('Export Excel Gagal')
            ->body('Server gagal memproses file laporan. Coba export ulang — jika masih gagal, hubungi admin.')
            ->danger()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url($panelPath))
                    ->markAsRead(),
            ])
            ->sendToDatabase($user);
    }
}
