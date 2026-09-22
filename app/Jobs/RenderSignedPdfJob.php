<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Models\Export;
use App\Services\LaporanService;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

#[Tries(3)]
#[FailOnTimeout]
class RenderSignedPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct(private int $exportId)
    {
        $this->onQueue('exports');
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['export', 'signed-pdf', "export:{$this->exportId}"];
    }

    public function handle(LaporanService $laporanService): void
    {
        $lock = Cache::lock("render_signed_pdf_{$this->exportId}", 180);

        if (! $lock->get()) {
            // Another render in progress — re-queue so we pick up latest signatures after it finishes
            $this->release(20);

            return;
        }

        try {
            $this->doRender($laporanService);
        } finally {
            $lock->release();
        }
    }

    private function doRender(LaporanService $laporanService): void
    {
        $export = Export::with('signatures.user')->findOrFail($this->exportId);

        $export->update(['status' => ExportStatus::Rendering]);

        $signers = $export->getSignersForPdf();
        $tmpPath = storage_path('app/private/exports/tmp_signed_'.uniqid().'.pdf');
        $laporanService->renderLaporanPdf($export, $signers, $tmpPath);

        $signedPath = 'exports/signed_'.basename($export->file_path ?? 'laporan.pdf');
        Storage::disk('local')->put($signedPath, file_get_contents($tmpPath));
        @unlink($tmpPath);

        // Verifikator dan Mengetahui tidak ikut menahan dokumen; lihat
        // Export::REQUIRED_SIGNATURE_SLOTS.
        $export->update([
            'signed_file_path' => $signedPath,
            'status' => $export->hasAllRequiredSignatures() ? ExportStatus::Signed : ExportStatus::Ready,
        ]);
    }

    public function failed(?\Throwable $e): void
    {
        $export = Export::find($this->exportId);
        if (! $export) {
            return;
        }

        if ($export->status === ExportStatus::Rendering) {
            $export->update(['status' => ExportStatus::Ready]);
        }

        if ($export->user) {
            Notification::make()
                ->title('Render TTD Gagal')
                ->body('Gagal memperbarui PDF setelah tanda tangan. Silakan coba tanda tangani ulang.')
                ->danger()
                ->sendToDatabase($export->user);
        }
    }
}
