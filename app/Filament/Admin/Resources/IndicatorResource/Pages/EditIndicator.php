<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Concerns\HasOrderedFormActions;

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
            $parts[] = 'Terakhir diperbarui '.$this->record->updated_at->translatedFormat('d M Y H:i');
        }
        $usage = $this->record->bookIndicators()->count();
        if ($usage > 0) {
            $parts[] = "Dipakai di {$usage} buku — perubahan dapat mempengaruhi laporan.";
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
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Indikator diperbarui')
            ->body($this->record->judul_indikator.' berhasil disimpan.');
    }
}
