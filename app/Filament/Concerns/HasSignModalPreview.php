<?php

namespace App\Filament\Concerns;

use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use Illuminate\Support\HtmlString;

trait HasSignModalPreview
{
    protected function buildSignModalContentFromSignature(array $arguments): HtmlString
    {
        $sig = ExportSignature::with(['user', 'export'])->find($arguments['signatureId'] ?? null);
        $viewer = auth()->user();

        // Admin may sign on behalf of an assignee. Every other role may only
        // inspect its own slot; fail closed before rendering personal data or
        // the stored signature image into the modal.
        if (! $viewer || (! $viewer->hasRole('admin') && $sig?->user_id !== $viewer->id)) {
            $sig = null;
        }

        $signer = $sig?->user;
        $export = $sig?->export;

        return $this->renderSignModalHtml($signer, $sig?->label_jabatan, $export);
    }

    protected function buildSignModalContentFromExport(Export $export): HtmlString
    {
        $user = auth()->user();
        $sig = $export->signatures()->where('user_id', $user->id)->whereNull('signed_at')->first();

        return $this->renderSignModalHtml($user, $sig?->label_jabatan, $export);
    }

    private function renderSignModalHtml(?User $signer, ?string $jabatan, ?Export $export): HtmlString
    {
        $typeLabel = match ($export?->type) {
            'laporan_unit_pdf' => 'Laporan Unit · PDF',
            'laporan_rs_pdf' => 'Laporan RS · PDF',
            'laporan_unit_excel' => 'Laporan Unit · Excel',
            'laporan_rs_excel' => 'Laporan RS · Excel',
            'pdsa_pdf' => 'PDSA · PDF',
            default => $export?->type ?? '—',
        };

        $sigImgHtml = '<span class="text-xs text-gray-400">Belum ada TTD</span>';
        if ($signer?->signature_path) {
            $path = storage_path('app/private/'.$signer->signature_path);
            if (file_exists($path)) {
                $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';
                $base64 = base64_encode(file_get_contents($path));
                $sigImgHtml = '<img src="data:'.$mime.';base64,'.$base64.'" class="max-h-24 max-w-48 object-contain">';
            }
        }

        $html = '
        <div class="mb-4 rounded-xl border border-gray-200 dark:border-white/10 overflow-hidden text-sm">
            <div class="px-4 py-3 bg-gray-50 dark:bg-white/5">
                <p class="font-semibold text-gray-800 dark:text-gray-100">'.e($typeLabel).'</p>
                <p class="text-xs text-gray-500 mt-0.5">'.e($export?->getPeriodeLabel() ?? '—').'</p>
            </div>
            <div class="px-4 py-3 flex items-center justify-between gap-4 border-t border-gray-100 dark:border-white/10">
                <div>
                    <p class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Penanda Tangan</p>
                    <p class="font-medium text-gray-800 dark:text-gray-100">'.e($signer?->name ?? '—').'</p>
                    <p class="text-xs text-gray-500">'.e($jabatan ?? '—').'</p>
                </div>
                <div class="shrink-0 bg-white dark:bg-white/5 rounded-lg border border-gray-200 dark:border-white/10 p-2 min-w-[80px] min-h-[56px] flex items-center justify-center">
                    '.$sigImgHtml.'
                </div>
            </div>
        </div>';

        return new HtmlString($html);
    }
}
