<?php

namespace App\Filament\Concerns;

use Filament\Resources\Pages\EditRecord;

trait HasOrderedFormActions
{
    protected function getFormActions(): array
    {
        if ($this instanceof EditRecord) {
            return [
                $this->getCancelFormAction()->label('Batal Edit'),
                $this->getSaveFormAction()->label('Simpan Perubahan'),
            ];
        }

        return [
            $this->getCancelFormAction()->label('Batal'),
            $this->getCreateFormAction(),
        ];
    }

    protected function getHeaderActions(): array
    {
        if (! ($this instanceof EditRecord)) {
            return [];
        }

        return [$this->getCancelFormAction()->label('Batal Edit')];
    }
}
