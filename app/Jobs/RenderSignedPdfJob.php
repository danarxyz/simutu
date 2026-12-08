<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Models\Export;
use App\Models\User;
use App\Services\LaporanService;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

#[Tries(3)]
#[FailOnTimeout]
class RenderSignedPdfJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Berapa putaran pemulihan (masing-masing 3 percobaan, lalu dijadwalkan
     * ulang oleh ReconcileStuckSignatureRenders) sebelum menyerah. Tanpa batas
     * ini PDF yang memang tidak bisa dirender, misalnya karena gambar tanda
     * tangan rusak, berputar selamanya dan menahan dokumen di Rendering.
     */
    public const MAX_RECOVERY_ROUNDS = 3;

    public int $timeout = 120;

    /**
     * Satu job tertunda per export. UntilProcessing (bukan ShouldBeUnique)
     * karena tanda tangan baru yang masuk saat render sedang berjalan harus
     * tetap bisa memicu render berikutnya. Kunci kedaluwarsa sendiri bila job
     * hilang dari antrian.
     */
    public int $uniqueFor = 900;

    public function __construct(private int $exportId)
    {
        $this->onQueue('exports');
    }

    public function uniqueId(): string
    {
        return (string) $this->exportId;
    }

    public static function failureCounterKey(int $exportId): string
    {
        return "signature_render_failures:{$exportId}";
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
            // Render lain untuk export ini sedang berjalan dengan data tanda
            // tangan yang mungkin sudah usang. Jadwalkan job baru, bukan
            // release(): release menghabiskan jatah percobaan lalu memicu
            // failed() dan notifikasi "tertunda" palsu.
            self::dispatch($this->exportId)->delay(now()->addSeconds(20));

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
        $export = Export::with('signatures.user')->find($this->exportId);

        // Export yang sudah gagal, kedaluwarsa, atau diganti versi baru tidak
        // boleh dihidupkan kembali menjadi Ready/Signed oleh job yang datang
        // terlambat: berkasnya mungkin sudah dibersihkan.
        if (! $export || ! in_array($export->status, [ExportStatus::Rendering, ExportStatus::Ready, ExportStatus::Signed], true)) {
            return;
        }

        // updated_at disegarkan juga saat status sudah Rendering: itulah yang
        // dibaca ReconcileStuckSignatureRenders untuk menilai render macet.
        $export->forceFill(['status' => ExportStatus::Rendering, 'updated_at' => now()])->save();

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

        Cache::forget(self::failureCounterKey($this->exportId));
    }

    public function failed(?\Throwable $e): void
    {
        $export = Export::find($this->exportId);

        // Status selain Rendering berarti render lain sudah menyelesaikannya
        // atau export sudah tidak berlaku; tidak ada yang perlu dipulihkan.
        if (! $export || $export->status !== ExportStatus::Rendering) {
            return;
        }

        $counterKey = self::failureCounterKey($this->exportId);
        Cache::add($counterKey, 0, now()->addDay());
        $rounds = (int) Cache::increment($counterKey);

        Cache::forget("signature_render_recovery:{$this->exportId}");

        if ($rounds >= self::MAX_RECOVERY_ROUNDS) {
            $this->giveUp($export, $e);

            return;
        }

        // Rendering tetap menjadi penanda pemulihan yang tahan lama. Tanda
        // tangan adalah catatan audit dan tidak pernah dihapus demi percobaan
        // ulang.
        $export->touch();

        // Hanya sekali per insiden, bukan setiap putaran pemulihan.
        if ($rounds === 1 && $export->user) {
            Notification::make()
                ->title('Render TTD tertunda')
                ->body('Tanda tangan Anda sudah tersimpan. Sistem akan mencoba membuat ulang PDF secara otomatis; tidak perlu menandatangani ulang.')
                ->warning()
                ->sendToDatabase($export->user);
        }
    }

    /**
     * Kembalikan export ke Ready supaya bisa diunduh dan slot lain tetap bisa
     * ditandatangani. Tanda tangan yang sudah ada tetap tersimpan; tanda tangan
     * berikutnya akan merender ulang PDF beserta semuanya.
     */
    private function giveUp(Export $export, ?\Throwable $e): void
    {
        $export->update(['status' => ExportStatus::Ready]);
        Cache::forget(self::failureCounterKey($this->exportId));

        Log::error('PDF bertanda tangan gagal dirender setelah beberapa putaran pemulihan.', [
            'export_id' => $this->exportId,
            'rounds' => self::MAX_RECOVERY_ROUNDS,
            'error' => $e?->getMessage(),
        ]);

        $notification = Notification::make()
            ->title('Render TTD gagal')
            ->body("PDF bertanda tangan untuk dokumen #{$this->exportId} gagal dibuat setelah beberapa kali percobaan. Tanda tangan tetap tersimpan dan dokumen dikembalikan ke status siap. Periksa gambar tanda tangan penanda tangan dan layanan PDF, lalu jalankan \"Buat Ulang PDF TTD\" di Riwayat Ekspor.")
            ->danger();

        $recipients = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->where('is_active', true)->get();
        if ($export->user) {
            $recipients->push($export->user);
        }

        $recipients->unique('id')->each(fn (User $user) => $notification->sendToDatabase($user));
    }
}
