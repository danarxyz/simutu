<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Enums\WaEventType;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use App\Services\WaNotificationService;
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
use Illuminate\Support\Facades\Storage;

#[Tries(3)]
#[FailOnTimeout]
class ExportLaporanPdfJob implements PreparesForDispatch, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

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
        return ['export', 'pdf', "export:{$this->exportId}", "user:{$this->userId}"];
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

        $export = Export::findOrFail($this->exportId);
        $tmpPath = storage_path('app/private/exports/tmp_'.uniqid().'.pdf');

        $this->createSignatureSlots();
        $reportData = $laporanService->buildCanonicalReportData($export);
        $dataHash = $laporanService->computeReportHash($reportData);
        \Log::info('[ExportJob] hash computed', ['export_id' => $this->exportId, 'hash' => $dataHash]);

        $laporanService->renderLaporanPdf($export, $export->getSignersForPdf(), $tmpPath);
        \Log::info('[ExportJob] pdf rendered, export->data_hash now='.var_export($export->data_hash, true));

        $periodeType = $this->filters['tampilan_periode'] ?? 'bulanan';
        $filename = sprintf('laporan-%s-%s-%s.pdf', $this->type, $periodeType, now()->format('YmdHis'));
        $path = 'exports/'.$filename;

        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        $updateResult = $export->update([
            'status' => ExportStatus::Ready,
            'file_path' => $path,
            'data_hash' => $export->data_hash ?? $dataHash,
            'expires_at' => now()->addDays(30),
        ]);
        \Log::info('[ExportJob] update result', ['result' => $updateResult, 'final_hash' => $export->fresh()->data_hash]);

        // Supersede previous exports for same type + periode + unit
        $this->supersedePreviousExports($this->exportId);

        $this->notifyManajemenIfLayerRequiresIt($export);

        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        Notification::make()
            ->title('Export PDF Selesai')
            ->body('File laporan PDF siap diunduh di Export History.')
            ->success()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url($panelPath)),
            ])
            ->sendToDatabase($user);
    }

    private function createSignatureSlots(): void
    {
        if ($this->type === 'unit') {
            $unitId = $this->filters['unit_id'] ?? null;
            $unit = Unit::find($unitId);
            $unitName = $unit?->name ?? '';

            // Resolve the unit PIC regardless of who triggered the export.
            // The exporter could be an admin, but disusun_oleh must reflect the
            // unit's penanggungjawab_unit who is accountable for the report.
            $unitPic = User::whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))
                ->whereHas('units', fn ($q) => $q->where('unit_id', $unitId))
                ->first();

            $picUserId = $unitPic?->id ?? $this->userId;
            $jabatanTtd = $unitPic
                ?->units()->where('unit_id', $unitId)->first()
                ?->pivot->jabatan_ttd
                ?? 'Ka./Ko. Unit '.strtoupper($unitName);

            // "Disetujui oleh" adalah atasan langsung unit (Kabid atau Kabag). Atasannya
            // berbeda tiap unit, sementara SignatureRole hanya mengenal cakupan unit/rs/all,
            // jadi penunjuknya diambil dari master Unit. Slotnya tetap dibuat walau atasannya
            // belum ditunjuk, supaya kotaknya tetap tercetak untuk ditandatangani manual.
            $slotAtasan = ExportSignature::firstOrCreate(
                ['export_id' => $this->exportId, 'slot' => 'disetujui'],
                [
                    'user_id' => $unit?->atasan_user_id,
                    'label_jabatan' => $unit?->jabatan_atasan ?: 'Atasan Langsung',
                    'sort_order' => 9000,
                    'signed_at' => null,
                    'signed_by_id' => null,
                ],
            );

            if ($slotAtasan->wasRecentlyCreated && $unit?->atasanUser) {
                Notification::make()
                    ->title('Anda Ditunjuk sebagai Penanda Tangan')
                    ->body("Laporan mutu {$unitName} menunggu persetujuan Anda sebagai {$slotAtasan->label_jabatan}.")
                    ->actions([
                        NotificationAction::make('lihat')
                            ->label('Buka Antrian TTD')
                            ->url(url('/admin/antrian-ttd')),
                    ])
                    ->sendToDatabase($unit->atasanUser);
            }

            // disusun_oleh: signed manually from unit Export History, not auto-signed
            ExportSignature::firstOrCreate(
                ['export_id' => $this->exportId, 'slot' => 'disusun_oleh'],
                [
                    'user_id' => $picUserId,
                    'label_jabatan' => $jabatanTtd,
                    'sort_order' => 9999,
                    'signed_at' => null,
                    'signed_by_id' => null,
                ],
            );
        }

        $exportType = $this->type === 'unit' ? 'unit' : 'rs';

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
                // Verifikator dan Mengetahui tidak menahan dokumen, jadi pesannya
                // memberitahukan terbitnya laporan, bukan menagih persetujuan.
                Notification::make()
                    ->title('Laporan Baru Terbit')
                    ->body("Laporan sudah terbit dan bisa Anda tanda tangani sebagai {$role->label_jabatan}. Tanda tangan ini tidak menahan penyelesaian dokumen.")
                    ->actions([
                        NotificationAction::make('lihat')
                            ->label('Buka Antrian TTD')
                            ->url(url('/admin/antrian-ttd')),
                    ])
                    ->sendToDatabase($role->user);
            }
        }
    }

    /**
     * Laporan INM/IMP-RS wajib menjangkau Direktur & Ketua Komite Mutu lewat WA
     * (tidak seperti laporan unit biasa, yang notifikasinya berhenti di Atasan
     * Langsung — lihat Export::notifyAtasanIfDisusunOlehSigned()). Admin tetap
     * boleh membantu tanda tangan atas nama mereka bila diperlukan, sama seperti
     * laporan unit biasa — permintaan ini hanya soal notifikasi, bukan TTD.
     */
    private function notifyManajemenIfLayerRequiresIt(Export $export): void
    {
        if ($this->type !== 'rs') {
            return;
        }

        $layerLabel = match ($this->layerFilter) {
            'nasional' => 'INM',
            'prioritas_rs' => 'IMP-RS',
            default => null,
        };

        if (! $layerLabel) {
            return;
        }

        app(WaNotificationService::class)->dispatchToRoles(
            WaEventType::LaporanRsTerbit,
            ['manajemen'],
            [
                'layer_label' => $layerLabel,
                'periode' => $export->getPeriodeLabel(),
            ],
            triggeredByUserId: $this->userId,
        );
    }

    private function supersedePreviousExports(int $currentExportId): void
    {
        $unitId = $this->filters['unit_id'] ?? null;
        $periode = $this->filters['tampilan_periode'] ?? null;
        $dinamis = $this->filters['dinamis'] ?? null;
        $tahun = $this->filters['tahun'] ?? null;

        Export::where('id', '!=', $currentExportId)
            ->where('type', $this->type === 'unit' ? 'laporan_unit_pdf' : 'laporan_rs_pdf')
            ->whereNotIn('status', [ExportStatus::Superseded, ExportStatus::Failed, ExportStatus::Expired])
            ->when($unitId, fn ($q) => $q->whereRaw("filters->>'unit_id' = ?", [(string) $unitId]))
            ->when($periode, fn ($q) => $q->whereRaw("filters->>'tampilan_periode' = ?", [$periode]))
            ->when($dinamis, fn ($q) => $q->whereRaw("filters->>'dinamis' = ?", [(string) $dinamis]))
            ->when($tahun, fn ($q) => $q->whereRaw("filters->>'tahun' = ?", [(string) $tahun]))
            ->update(['status' => ExportStatus::Superseded]);
    }

    public function failed(?\Throwable $e): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        $panelPath = $this->type === 'unit' ? '/unit/export-history' : '/admin/export-history';

        if ($user) {
            Notification::make()
                ->title('Export PDF Gagal')
                ->body('Server gagal memproses file laporan. Coba export ulang — jika masih gagal, hubungi admin.')
                ->danger()
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Export History')
                        ->url(url($panelPath)),
                ])
                ->sendToDatabase($user);
        }
    }
}
