<?php

namespace App\Jobs;

use App\Models\Export;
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
use setasign\Fpdi\Fpdi;

#[Tries(3)]
#[FailOnTimeout]
class SignExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public function __construct(
        private int $exportId,
        private int $signerId,
        private int $signingUserId,
        private int $signStep,
    ) {
        $this->onQueue('exports');
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(): void
    {
        $export = Export::findOrFail($this->exportId);
        $signer = User::findOrFail($this->signerId);

        $sourcePath = $this->signStep === 1
            ? $export->file_path
            : ($export->signed_file_path ?? $export->file_path);

        if (! $sourcePath || ! Storage::disk('local')->exists($sourcePath)) {
            throw new \RuntimeException("Export file not found: {$sourcePath}");
        }

        $signedPath = 'exports/signed_step' . $this->signStep . '_' . basename($sourcePath);
        $signedAbsolute = storage_path('app/private/' . $signedPath);
        @mkdir(dirname($signedAbsolute), 0755, true);

        $sourceAbsolute = storage_path('app/private/' . $sourcePath);

        $this->overlaySignature($sourceAbsolute, $signedAbsolute, $signer);

        if ($this->signStep === 1) {
            $export->update([
                'first_signer_id'  => $this->signerId,
                'first_signed_at'  => now(),
                'status'           => 'pending_second_signature',
                'signed_file_path' => $signedPath,
            ]);

            $admins = User::role('admin')->get();
            Notification::make()
                ->title('Laporan Menunggu TTD Kedua')
                ->body("Laporan menunggu tanda tangan kedua.")
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Antrian TTD')
                        ->url(url('/admin/antrian-ttd')),
                ])
                ->sendToDatabase($admins);
        } else {
            $export->update([
                'second_signer_id' => $this->signerId,
                'second_signed_at' => now(),
                'status'           => 'signed',
                'signed_file_path' => $signedPath,
            ]);

            Notification::make()
                ->title('Laporan Sudah Ditandatangani')
                ->body('Laporan Anda telah ditandatangani dan siap diunduh.')
                ->success()
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Export History')
                        ->url(url('/unit/export-history')),
                ])
                ->sendToDatabase($export->user);
        }

        activity('export')
            ->causedBy(User::find($this->signingUserId))
            ->performedOn($export)
            ->withProperties([
                'signer_id' => $this->signerId,
                'sign_step' => $this->signStep,
                'ip'        => request()->ip(),
            ])
            ->log("ttd_step_{$this->signStep}");
    }

    private function overlaySignature(string $sourcePath, string $outputPath, User $signer): void
    {
        $pdf = new Fpdi();
        $pdf->setSourceFile($sourcePath);
        $pageCount = $pdf->setSourceFile($sourcePath);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);

            $orientation = $size['width'] > $size['height'] ? 'L' : 'P';
            $pdf->addPage($orientation, [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl, 0, 0, $size['width'], $size['height']);

            if ($i === $pageCount) {
                $this->applySignatureToPage($pdf, $signer, $size);
            }
        }

        $pdf->output('F', $outputPath);
    }

    private function applySignatureToPage(Fpdi $pdf, User $signer, array $pageSize): void
    {
        $w = $pageSize['width'];
        $h = $pageSize['height'];

        // Signature block: bottom-right quadrant
        $blockX = $w * 0.55;
        $blockY = $h - 50;

        $pdf->setFont('Helvetica', '', 8);
        $pdf->setTextColor(60, 60, 60);
        $pdf->text($blockX, $blockY, 'Ditandatangani oleh:');
        $pdf->text($blockX, $blockY + 5, now()->format('d/m/Y H:i'));

        if ($signer->signature_path) {
            $sigAbsPath = storage_path('app/private/' . $signer->signature_path);
            if (file_exists($sigAbsPath)) {
                $pdf->image($sigAbsPath, $blockX, $blockY + 7, 40);
            }
        }

        $pdf->setFont('Helvetica', 'B', 9);
        $pdf->text($blockX, $blockY + 30, $signer->name);
    }

    public function failed(?\Throwable $exception): void
    {
        Export::where('id', $this->exportId)->update(['status' => 'failed']);

        $export = Export::find($this->exportId);
        if ($export) {
            Notification::make()
                ->title('Tanda Tangan Gagal')
                ->body('Proses tanda tangan dokumen gagal. Silakan coba lagi.')
                ->danger()
                ->sendToDatabase($export->user);
        }
    }
}
