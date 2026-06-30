<?php

namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getCancelFormAction(),
            Action::make('toggleActive')
                ->label(fn () => $this->record->is_active ? 'Nonaktifkan Unit' : 'Aktifkan Unit')
                ->color('gray')
                ->icon(fn () => $this->record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-check-circle')
                ->requiresConfirmation()
                ->modalHeading(fn () => $this->record->is_active ? 'Nonaktifkan Unit Ini?' : 'Aktifkan Kembali Unit Ini?')
                ->modalDescription(fn () => $this->record->is_active ? 'Unit ini akan dinonaktifkan. Operator tidak dapat menginput data baru untuk unit ini, namun data yang sudah ada tetap tersimpan.' : 'Unit ini akan diaktifkan kembali. Operator dapat melakukan input data seperti biasa.')
                ->modalSubmitActionLabel(fn () => $this->record->is_active ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->action(function () {
                    $this->record->update(['is_active' => ! $this->record->is_active]);
                    Notification::make()
                        ->title($this->record->is_active ? 'Unit diaktifkan' : 'Unit dinonaktifkan')
                        ->duration(3000)->success()
                        ->send();
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
            Action::make('save')
                ->label('Simpan Perubahan')
                ->color('primary')
                ->action(fn () => $this->save()),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
