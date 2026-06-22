<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Enums\BookStatus;
use App\Filament\Admin\Resources\BookResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Informasi';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-information-circle';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('activate')
                ->label('Aktifkan Buku')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => in_array($this->getRecord()->status, [BookStatus::Draft, BookStatus::Archived], true))
                ->modalHeading(fn () => BookResource::getActivationConfirmation($this->getRecord())['heading'])
                ->modalDescription(fn () => BookResource::getActivationConfirmation($this->getRecord())['description'])
                ->modalSubmitActionLabel(fn () => BookResource::getActivationConfirmation($this->getRecord())['submit_label'])
                ->requiresConfirmation()
                ->action(function (): void {
                    BookResource::activateBook($this->getRecord());

                    if ($this->getRecord()->fresh()->status === BookStatus::Active) {
                        $this->redirect($this->getResource()::getUrl('index'), navigate: true);
                    }
                }),
            Action::make('archive')
                ->label('Arsipkan Buku')
                ->icon('heroicon-o-archive-box')
                ->color('warning')
                ->visible(fn () => $this->getRecord()->status === BookStatus::Active)
                ->requiresConfirmation()
                ->modalHeading('Arsipkan buku ini?')
                ->modalSubmitActionLabel('Ya, Arsipkan')
                ->action(function (): void {
                    BookResource::archiveBook($this->getRecord());
                    $this->redirect($this->getResource()::getUrl('index'), navigate: true);
                }),
            DeleteAction::make()
                ->visible(fn () => $this->getRecord()->status === BookStatus::Draft),
            $this->getCancelFormAction()
                ->label('Batal Edit')
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi Pembatalan')
                ->modalDescription('Apakah Anda yakin ingin membatalkan? Perubahan yang belum disimpan akan hilang.')
                ->modalSubmitActionLabel('Ya, Batal')
                ->modalCancelActionLabel('Kembali'),
            $this->getSaveFormAction()->label('Simpan Perubahan')->formId('form'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
