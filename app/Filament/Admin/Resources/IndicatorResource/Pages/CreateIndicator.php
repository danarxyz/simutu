<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use App\Models\Indicator;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateIndicator extends CreateRecord
{
    protected static string $resource = IndicatorResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Indikator';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')
                ->label('Simpan Draft')
                ->tooltip('Simpan progress tanpa harus mengisi seluruh form')
                ->color('gray')
                ->icon('heroicon-m-bookmark')
                ->action('saveDraft'),

            // Tanpa ini draft yang dimuat otomatis tidak punya jalan keluar:
            // setiap kali halaman dibuka isian lama kembali muncul, dan
            // memulai indikator yang benar-benar baru jadi mustahil.
            Action::make('discardDraft')
                ->label('Buang Draft')
                ->tooltip('Hapus draft tersimpan dan mulai dari form kosong')
                ->color('danger')
                ->icon('heroicon-m-trash')
                ->visible(fn () => $this->currentDraft() !== null)
                ->requiresConfirmation()
                ->modalHeading('Buang draft tersimpan?')
                ->modalDescription('Isian yang tersimpan sebagai draft akan dihapus permanen dan form dikosongkan.')
                ->modalSubmitActionLabel('Ya, Buang')
                ->modalCancelActionLabel('Tidak, Batal')
                ->action('discardDraft'),
        ];
    }

    public function discardDraft(): void
    {
        $this->currentDraft()?->forceDelete();
        $this->form->fill();

        Notification::make()
            ->title('Draft dibuang')
            ->body('Form dikosongkan dan siap diisi ulang.')
            ->duration(3000)->success()->send();
    }

    /**
     * Draft milik pengguna saat ini, atau null bila belum pernah menyimpan.
     *
     * Kepemilikan dibaca dari baris draftnya, bukan dari sesi. Penanda berbasis
     * sesi ikut hilang saat pengguna login ulang, sehingga draftnya menjadi
     * yatim: barisnya tetap ada tetapi tidak bisa ditemukan dari layar mana
     * pun, dan yang terlihat adalah form kosong seolah pekerjaannya hilang.
     */
    private function currentDraft(): ?Indicator
    {
        return Indicator::query()
            ->whereNotNull('draft_data')
            ->where('draft_owner_id', auth()->id())
            ->latest('id')
            ->first();
    }

    public function saveDraft(): void
    {
        $data = $this->form->getRawState();
        $draft = $this->currentDraft();

        if ($draft) {
            $draft->update(['draft_data' => $data]);
        } else {
            Indicator::create([
                'judul_indikator' => $data['judul_indikator'] ?? '[Draft]',
                'layer' => $data['layer'] ?? 'unit',
                'is_active' => false,
                'draft_data' => $data,
                'draft_owner_id' => auth()->id(),
            ]);
        }

        Notification::make()
            ->title('Draft indikator tersimpan')
            ->body('Lanjutkan pengisian kapan saja dari halaman ini, termasuk setelah login ulang.')
            ->duration(3000)->success()->send();
    }

    public function mount(): void
    {
        parent::mount();

        if ($draft = $this->currentDraft()) {
            $this->form->fill($draft->draft_data ?? []);

            Notification::make()
                ->title('Draft sebelumnya dimuat')
                ->body('Isian terakhir Anda dikembalikan. Tekan Buat bila sudah lengkap.')
                ->duration(5000)->info()->send();
        }
    }

    protected function afterCreate(): void
    {
        $this->currentDraft()?->forceDelete();

        session()->flash('highlight_indicator_id', $this->record->getKey());
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction(),
            Action::make('saveDraftForm')
                ->label('Simpan Draft')
                ->tooltip('Simpan progress tanpa harus mengisi seluruh form')
                ->color('gray')
                ->icon('heroicon-m-bookmark')
                ->action('saveDraft'),
            $this->getCreateFormAction(),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->normalizeRichTextFields($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Indikator dibuat')
            ->body($this->record->judul_indikator.' berhasil ditambahkan ke Kamus Indikator.');
    }

    /** RichEditor v5 returns TipTap JSON array when untouched; strings from crafted requests are sanitized too. */
    private function normalizeRichTextFields(array $data): array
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
        // Remove event handler attributes (onclick, onerror, etc.)
        $html = preg_replace('/\s+on\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)/i', '', $html);
        // Remove javascript: and data: from any remaining attributes
        $html = preg_replace('/\s+\w[\w-]*\s*=\s*(?:"(?:javascript|data):[^"]*"|\'(?:javascript|data):[^\']*\')/i', '', $html);

        return $html;
    }
}
