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
            $this->getCancelFormAction()->label('Batal Edit'),
            $this->getSaveFormAction()->label('Simpan Perubahan')->formId('form'),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
