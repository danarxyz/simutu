<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use App\Models\Export;
use App\Models\User;
use App\Services\KamusPdfAssembler;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

#[Tries(3)]
#[FailOnTimeout]
class AssembleKamusRsPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public function __construct(
        private readonly int $bookId,
        private readonly int $userId,
        private readonly int $exportId,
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
        return ['export', 'kamus-rs', 'pdf-assembly', "book:{$this->bookId}", "export:{$this->exportId}", "user:{$this->userId}"];
    }

    public function handle(KamusPdfAssembler $assembler): void
    {
        $book = Book::findOrFail($this->bookId);
        $export = Export::findOrFail($this->exportId);

        $destPath = $assembler->assemble($book, isPreview: false);

        $export->update([
            'status' => ExportStatus::Ready,
            'file_path' => $destPath,
            'expires_at' => now()->addDays(365),
        ]);

        $user = User::find($this->userId);
        if ($user) {
            Notification::make()
                ->title('Kamus RS selesai diterbitkan')
                ->body('PDF final Kamus Mutu RS siap diunduh di Riwayat Ekspor.')
                ->success()
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Riwayat Ekspor')
                        ->url(BookResource::getUrl('ekspor', ['record' => $this->bookId]))
                        ->markAsRead(),
                ])
                ->sendToDatabase($user);
        }
    }

    public function failed(?Throwable $e): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $msg = mb_strtolower($e?->getMessage() ?? '');
        $body = match (true) {
            str_contains($msg, 'belum lengkap') => 'Penerbitan gagal. Pastikan semua dokumen upload sudah lengkap sebelum menerbitkan.',
            str_contains($msg, 'storage') || str_contains($msg, 'write') => 'Penerbitan gagal. Gagal menyimpan berkas. Periksa kapasitas penyimpanan.',
            default => 'Penerbitan gagal. Server PDF tidak merespons. Coba lagi atau hubungi administrator.',
        };

        Notification::make()
            ->title('Penerbitan Kamus RS gagal')
            ->body($body)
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
