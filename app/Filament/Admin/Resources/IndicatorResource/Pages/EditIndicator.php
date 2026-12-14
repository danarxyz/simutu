<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Enums\SatuanPengukur;
use App\Filament\Admin\Resources\IndicatorResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Models\BookIndicator;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditIndicator extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = IndicatorResource::class;

    public function getTitle(): string
    {
        return 'Ubah Indikator: '.$this->record->judul_indikator;
    }

    public function getSubheading(): ?string
    {
        $parts = [];
        if ($this->record->updated_at) {
            $parts[] = 'Terakhir diperbarui '.$this->record->updated_at->translatedFormat('d F Y H:i');
        }
        $usage = $this->record->bookIndicators()->count();
        if ($usage > 0) {
            $parts[] = "Dipakai di {$usage} buku. Mengganti satuan ikut mengubah buku aktif dan draft; judul dan target saja tidak.";
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getCancelFormAction(),
            Action::make('toggleActive')
                ->label(fn () => $this->record->is_active ? 'Nonaktifkan Indikator' : 'Aktifkan Indikator')
                ->color('gray')
                ->icon(fn () => $this->record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-check-circle')
                ->requiresConfirmation()
                ->modalHeading(fn () => $this->record->is_active ? 'Nonaktifkan Indikator Ini?' : 'Aktifkan Kembali Indikator Ini?')
                ->modalDescription(fn () => $this->record->is_active
                    ? 'Indikator ini akan dinonaktifkan dan tidak akan muncul sebagai pilihan input di unit. Data yang sudah diinput tetap tersimpan.'
                    : 'Indikator ini akan diaktifkan kembali dan dapat digunakan untuk input data di unit.')
                ->modalSubmitActionLabel(fn () => $this->record->is_active ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->action(function () {
                    $newState = ! $this->record->is_active;
                    $this->record->update(['is_active' => $newState]);
                    Notification::make()
                        ->title($newState ? 'Indikator diaktifkan' : 'Indikator dinonaktifkan')
                        ->duration(3000)->success()
                        ->send();
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        session()->flash('highlight_indicator_id', $this->record->getKey());

        $tahun = $this->record->bukuDiselaraskan?->map(fn (BookIndicator $row) => $row->book->year)->unique()->sort()->implode(', ');

        if (filled($tahun)) {
            Notification::make()
                ->title("Buku {$tahun} ikut diperbarui")
                ->body('Satuan, uraian, dan target yang menyertainya sudah sama dengan kamus. Capaian di laporan dihitung ulang dengan satuan '
                    .SatuanPengukur::fromNullable($this->record->satuan_pengukur)->getLabel().'.')
                ->duration(8000)->info()->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $raw = $data['cara_pengambilan_sample'] ?? null;

        if (! $raw) {
            return $data;
        }

        // Migrate old single-word keys to new composed string format
        $legacyMap = [
            'total' => ['tipe' => 'total', 'metode' => null],
            'random' => ['tipe' => 'non_probability', 'metode' => 'consecutive'],
            'stratified' => ['tipe' => 'probability', 'metode' => 'stratified'],
            'systematic' => ['tipe' => 'probability', 'metode' => 'systematic'],
        ];
        if (isset($legacyMap[$raw])) {
            $data['_cara_sampling_tipe'] = $legacyMap[$raw]['tipe'];
            $data['_cara_sampling_metode'] = $legacyMap[$raw]['metode'];

            return $data;
        }

        // Parse composed string: "Probability Sampling – Simple Random Sampling"
        if (str_contains($raw, 'Total')) {
            $data['_cara_sampling_tipe'] = 'total';
            $data['_cara_sampling_metode'] = null;
        } elseif (str_starts_with($raw, 'Non-Probability')) {
            $data['_cara_sampling_tipe'] = 'non_probability';
            $metodeStr = trim(substr($raw, (int) strrpos($raw, '–') + 2));
            $data['_cara_sampling_metode'] = match (true) {
                str_contains($metodeStr, 'Consecutive') => 'consecutive',
                str_contains($metodeStr, 'Purposive') => 'purposive',
                default => null,
            };
        } elseif (str_starts_with($raw, 'Probability')) {
            $data['_cara_sampling_tipe'] = 'probability';
            $metodeStr = trim(substr($raw, (int) strrpos($raw, '–') + 2));
            $data['_cara_sampling_metode'] = match (true) {
                str_contains($metodeStr, 'Simple Random') => 'simple_random',
                str_contains($metodeStr, 'Systematic') => 'systematic',
                str_contains($metodeStr, 'Stratified') => 'stratified',
                default => null,
            };
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $richFields = ['dasar_pemikiran', 'tujuan_peningkatan_mutu', 'definisi_operasional', 'kriteria_inklusi', 'kriteria_eksklusi'];

        foreach ($richFields as $field) {
            if (! isset($data[$field]) || $data[$field] === null) {
                continue;
            }

            $html = is_array($data[$field])
                ? RichContentRenderer::make($data[$field])->toHtml()
                : (string) $data[$field];

            $data[$field] = strip_tags($html) === '' ? null : $this->sanitizeRichHtml($html);
        }

        unset($data['_cara_sampling_tipe'], $data['_cara_sampling_metode'], $data['_metodologi_template']);

        return $data;
    }

    /** Whitelist only formatting tags from our toolbar; strip event handlers and JS protocols. */
    private function sanitizeRichHtml(string $html): string
    {
        $html = strip_tags($html, '<p><strong><em><ul><ol><li><br>');
        $html = preg_replace('/\s+on\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)/i', '', $html);
        $html = preg_replace('/\s+\w[\w-]*\s*=\s*(?:"(?:javascript|data):[^"]*"|\'(?:javascript|data):[^\']*\')/i', '', $html);

        return $html;
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Indikator diperbarui')
            ->body($this->record->judul_indikator.' berhasil disimpan.');
    }
}
