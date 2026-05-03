<?php

namespace App\Jobs;

use App\Exports\LaporanRsExport;
use App\Exports\LaporanUnitExport;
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

#[Tries(3)]
#[FailOnTimeout]
class ExportLaporanExcelJob implements ShouldQueue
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

        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        Export::where('id', $this->exportId)->update([
            'status'    => 'ready',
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
            ->title('Export Excel Gagal')
            ->body('File tidak berhasil diproses. Silakan coba export ulang.')
            ->danger()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url($panelPath)),
            ])
            ->sendToDatabase($user);
    }
}
