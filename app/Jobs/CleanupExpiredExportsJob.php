<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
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

#[Tries(1)]
#[FailOnTimeout]
class CleanupExpiredExportsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'export-cleanup'];
    }

    public function handle(): void
    {
        $this->expireStaleExports();
        $this->failStuckProcessingExports();
    }

    private function expireStaleExports(): void
    {
        Export::whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->where('status', '!=', ExportStatus::Expired)
            ->chunkById(100, function ($exports) {
                foreach ($exports as $export) {
                    foreach ([$export->file_path, $export->signed_file_path] as $path) {
                        if ($path && Storage::disk('local')->exists($path)) {
                            Storage::disk('local')->delete($path);
                        }
                    }

                    $export->update([
                        'status' => ExportStatus::Expired,
                        'file_path' => null,
                        'signed_file_path' => null,
                    ]);
                }
            });
    }

    private function failStuckProcessingExports(): void
    {
        // Exports stuck at processing for > 30 min — job was lost (queue flush, worker SIGKILL, Redis restart)
        // Max legitimate runtime: 60s timeout × 3 tries + 120s max backoff ≈ 5 min. 30 min is conservative.
        Export::where('status', ExportStatus::Processing)
            ->where('created_at', '<', now()->subMinutes(30))
            ->with('user')
            ->chunkById(100, function ($exports) {
                foreach ($exports as $export) {
                    $export->update(['status' => ExportStatus::Failed]);

                    $user = $export->user;
                    if (! $user instanceof User) {
                        continue;
                    }

                    $panelPath = str_contains($export->type, 'unit')
                        ? '/unit/export-history'
                        : '/admin/export-history';

                    Notification::make()
                        ->title('Export Gagal')
                        ->body('Proses export tidak selesai karena server mengalami gangguan. Silakan export ulang.')
                        ->danger()
                        ->actions([
                            NotificationAction::make('lihat')
                                ->label('Buka Export History')
                                ->url(url($panelPath))
                                ->markAsRead(),
                        ])
                        ->sendToDatabase($user);
                }
            });
    }
}
