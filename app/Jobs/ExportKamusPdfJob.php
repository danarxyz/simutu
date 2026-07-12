<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\KamusService;
use App\Services\KamusUnitPdfService;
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
use League\Flysystem\UnableToWriteFile;
use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Throwable;

#[Tries(3)]
#[FailOnTimeout]
class ExportKamusPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public function __construct(
        private readonly int $bookId,
        private readonly string $type, // 'rs' | 'unit'
        private readonly int $userId,
        private readonly int $exportId,
        private readonly ?int $unitId = null,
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
        return ['export', 'kamus', 'pdf', "book:{$this->bookId}", "export:{$this->exportId}", "user:{$this->userId}"];
    }

    public function handle(KamusService $kamusService, KamusUnitPdfService $kamusUnitPdfService): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $export = Export::findOrFail($this->exportId);
        $book = Book::findOrFail($this->bookId);

        $tmpPath = storage_path('app/private/exports/tmp_kamus_'.uniqid().'.pdf');
        @mkdir(dirname($tmpPath), 0755, true);

        $this->createSignatureSlots();

        $signers = $export->signatures()->with('user')->get()->keyBy('slot');

        if ($this->type === 'rs') {
            $data = $kamusService->buildRsData($book);
            $manualSections = $kamusService->getManualSections($book, 'rs');
            $view = 'exports.kamus-rs-pdf';
        } else {
            $unit = Unit::findOrFail($this->unitId);
            $path = $kamusUnitPdfService->generate($book, $unit);

            $export->update([
                'status' => ExportStatus::Ready,
                'file_path' => $path,
                'expires_at' => now()->addDays(365),
            ]);

            $this->notifySuccess($user);

            return;
        }

        $driver = new GotenbergDriver(config('laravel-pdf.gotenberg'));

        Pdf::view($view, array_merge($data, [
            'signers' => $signers,
            'manualSections' => $manualSections,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ]))
            ->setDriver($driver)
            ->format('a4')
            ->save($tmpPath);

        $filename = sprintf('kamus-%s-%s-%s.pdf', $this->type, $book->year, now()->format('YmdHis'));
        $path = 'exports/'.$filename;

        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        $export->update([
            'status' => ExportStatus::Ready,
            'file_path' => $path,
            'expires_at' => now()->addDays(365),
        ]);

        $this->notifySuccess($user);
    }

    private function notifySuccess(User $user): void
    {
        Notification::make()
            ->title('Kamus PDF Selesai')
            ->body('File Kamus Profil Mutu siap diunduh di Export History.')
            ->success()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url('/admin/export-history'))
                    ->markAsRead(),
            ])
            ->sendToDatabase($user);
    }

    private function createSignatureSlots(): void
    {
        $exportType = $this->type === 'rs' ? 'kamus_rs' : 'kamus_unit';

        foreach (SignatureRole::forExportType($exportType) as $role) {
            $signature = ExportSignature::firstOrCreate(
                ['export_id' => $this->exportId, 'slot' => $role->slot],
                [
                    'user_id' => $role->user_id,
                    'label_jabatan' => $role->label_jabatan,
                    'sort_order' => $role->sort_order,
                    'signed_at' => null,
                    'signed_by_id' => null,
                ],
            );

            if ($signature->wasRecentlyCreated && $role->user) {
                Notification::make()
                    ->title('Anda Ditunjuk sebagai Penanda Tangan')
                    ->body("Dokumen Kamus Profil Mutu perlu tanda tangan Anda sebagai {$role->label_jabatan}.")
                    ->actions([
                        NotificationAction::make('lihat')
                            ->label('Buka Antrian TTD')
                            ->url(url('/admin/antrian-ttd'))
                            ->markAsRead(),
                    ])
                    ->sendToDatabase($role->user);
            }
        }
    }

    public function failed(?Throwable $e): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        if ($user) {
            $message = $this->failureMessage($e);

            Notification::make()
                ->title('Penerbitan gagal')
                ->body($message)
                ->danger()
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Riwayat Ekspor')
                        ->url(BookResource::getUrl('ekspor', ['record' => $this->bookId]))
                        ->markAsRead(),
                ])
                ->sendToDatabase($user);
        }
    }

    private function failureMessage(?Throwable $e): string
    {
        if ($e instanceof ProcessTimedOutException) {
            return 'Penerbitan memakan waktu terlalu lama. Kemungkinan karena jumlah indikator yang besar. Coba lagi.';
        }

        if ($e instanceof UnableToWriteFile) {
            return 'Penerbitan gagal. Gagal menyimpan berkas. Periksa kapasitas penyimpanan.';
        }

        $message = mb_strtolower($e?->getMessage() ?? '');

        if (str_contains($message, 'timeout') || str_contains($message, 'timed out')) {
            return 'Penerbitan memakan waktu terlalu lama. Kemungkinan karena jumlah indikator yang besar. Coba lagi.';
        }

        if (str_contains($message, 'storage') || str_contains($message, 'write') || str_contains($message, 'disk')) {
            return 'Penerbitan gagal. Gagal menyimpan berkas. Periksa kapasitas penyimpanan.';
        }

        if (str_contains($message, 'gotenberg') || str_contains($message, 'connection') || str_contains($message, 'connect')) {
            return 'Penerbitan gagal. Server PDF tidak merespons. Coba lagi atau hubungi administrator.';
        }

        return 'Penerbitan gagal. Server PDF tidak merespons. Coba lagi atau hubungi administrator.';
    }
}
