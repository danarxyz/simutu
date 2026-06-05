<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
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
