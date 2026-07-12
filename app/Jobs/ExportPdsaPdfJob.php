<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Models\Export;
use App\Models\PdsaRecord;
use App\Models\User;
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
use Spatie\LaravelPdf\Facades\Pdf;

#[Tries(3)]
#[FailOnTimeout]
class ExportPdsaPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct(
        private int $userId,
        private int $exportId,
        private array $pdsaRecordIds,
        private ?int $signerId = null,
    ) {
        $this->onQueue('exports');
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['export', 'pdsa', 'pdf', "export:{$this->exportId}", "user:{$this->userId}"];
    }

    public function handle(): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $signer = $this->signerId ? User::find($this->signerId) : null;

        $records = PdsaRecord::withoutGlobalScopes()
            ->whereIn('id', $this->pdsaRecordIds)
            ->with(['mapping.unit', 'mapping.bookIndicator.indicator', 'submittedBy'])
            ->get();

        if ($records->isEmpty()) {
            Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

            Notification::make()
                ->title('Export Gagal — Tidak Ada Data')
                ->body('Tidak ada dokumen PDSA yang cocok dengan pilihan kamu. Pastikan ada PDSA dengan status "Diverifikasi" sebelum export.')
                ->danger()
                ->sendToDatabase($user);

            return;
        }

        $tmpPath = storage_path('app/private/exports/tmp_pdsa_'.uniqid().'.pdf');
        @mkdir(dirname($tmpPath), 0755, true);

        Pdf::view('exports.pdsa-pdf', [
            'records' => $records,
            'signer' => $signer,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])
            ->format('a4')
            ->portrait()
            ->save($tmpPath);

        $filename = sprintf(
            'pdsa-%s-%s.pdf',
            count($this->pdsaRecordIds) === 1 ? 'single' : 'bulk',
            now()->format('YmdHis'),
        );

        $path = 'exports/'.$filename;
        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        Export::where('id', $this->exportId)->update([
            'status' => ExportStatus::Ready,
            'file_path' => $path,
            'expires_at' => now()->addDays(30),
        ]);

        Notification::make()
            ->title('Export PDF PDSA Selesai')
            ->body('File dokumen PDSA siap diunduh di Export History.')
            ->success()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url('/unit/export-history'))
                    ->markAsRead(),
            ])
            ->sendToDatabase($user);
    }

    public function failed(?\Throwable $exception): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        Notification::make()
            ->title('Export PDF PDSA Gagal')
            ->body('Server gagal memproses file dokumen. Coba export ulang — jika masih gagal, hubungi admin.')
            ->danger()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url('/unit/export-history'))
                    ->markAsRead(),
            ])
            ->sendToDatabase($user);
    }
}
