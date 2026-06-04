<?php

namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use Filament\Resources\Pages\CreateRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class CreateUnit extends CreateRecord
{
    use HasOrderedFormActions;
    protected static string $resource = UnitResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Unit';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
