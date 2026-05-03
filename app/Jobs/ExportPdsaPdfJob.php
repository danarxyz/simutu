<?php

namespace App\Jobs;

use App\Models\PdsaRecord;
use App\Models\User;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

class ExportPdsaPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private int $userId,
        private array $pdsaRecordIds,
        private ?int $signerId = null,
    ) {
        $this->onQueue('exports');
    }

    public function handle(): void
    {
        $user = User::find($this->userId);
        if (!$user) return;

        $signer = $this->signerId ? User::find($this->signerId) : null;

        $records = DB::transaction(function () {
            // Need to disable UnitScope globally so Admin can fetch any unit's PDSA
            return PdsaRecord::withoutGlobalScopes()
                ->whereIn('id', $this->pdsaRecordIds)
                ->with(['mapping.unit', 'mapping.bookIndicator.indicator', 'submittedBy'])
                ->get();
        });

        if ($records->isEmpty()) {
            Notification::make()
                ->title('Export Gagal')
                ->body('Tidak ada data PDSA yang dapat diekspor.')
                ->danger()
                ->sendToDatabase($user);
            return;
        }

        $tmpPath = storage_path('app/private/exports/tmp_pdsa_' . uniqid() . '.pdf');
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

        $path = 'exports/' . $filename;
        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        $url = route('export.download', ['path' => $path, 'expires' => now()->addMinutes(30)->timestamp]);

        Notification::make()
            ->title('Export PDF PDSA Selesai')
            ->body('File dokumen PDSA siap diunduh. Link berlaku 30 menit.')
            ->success()
            ->actions([
                NotificationAction::make('download')
                    ->label('Unduh PDF')
                    ->url($url)
                    ->openUrlInNewTab(),
            ])
            ->sendToDatabase($user);
    }
}
