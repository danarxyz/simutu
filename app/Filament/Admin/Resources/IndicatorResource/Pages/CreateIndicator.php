<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use App\Models\Indicator;
use Filament\Actions\Action;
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
                ->icon('heroicon-o-bookmark')
                ->action('saveDraft'),
        ];
    }

    public function saveDraft(): void
    {
        $data = $this->form->getRawState();

        $sessionKey = 'indicator_draft_id_'.auth()->id();
        $draftId = session($sessionKey);
        $draft = $draftId ? Indicator::find($draftId) : null;

        if ($draft) {
            $draft->update(['draft_data' => $data]);
        } else {
            $draft = Indicator::create([
                'judul_indikator' => $data['judul_indikator'] ?? '[Draft]',
                'layer' => $data['layer'] ?? 'unit',
                'definisi_operasional' => $data['definisi_operasional'] ?? null,
                'is_active' => false,
                'draft_data' => $data,
            ]);
            session([$sessionKey => $draft->id]);
        }

        Notification::make()
            ->title('Draft indikator tersimpan')
            ->body('Lanjutkan pengisian kapan saja dari halaman ini.')
            ->duration(3000)->success()->send();
    }

    public function mount(): void
    {
        parent::mount();

        $sessionKey = 'indicator_draft_id_'.auth()->id();
        if (($draftId = session($sessionKey)) && $draft = Indicator::find($draftId)) {
            $this->form->fill($draft->draft_data ?? []);
        }
    }

    protected function afterCreate(): void
    {
        $sessionKey = 'indicator_draft_id_'.auth()->id();
        if ($draftId = session($sessionKey)) {
            Indicator::find($draftId)?->forceDelete();
            session()->forget($sessionKey);
        }

        session()->flash('highlight_indicator_id', $this->record->getKey());
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            Action::make('saveDraftForm')
                ->label('Simpan Draft')
                ->tooltip('Simpan progress tanpa harus mengisi seluruh form')
                ->color('gray')
                ->icon('heroicon-o-bookmark')
                ->action('saveDraft'),
            $this->getCancelFormAction(),
        ];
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
}
