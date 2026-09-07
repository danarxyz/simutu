<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use App\Filament\Concerns\HasOrderedFormActions;
use Filament\Resources\Pages\CreateRecord;

class CreateWaTemplate extends CreateRecord
{
    use HasOrderedFormActions;

    protected static string $resource = WaTemplateResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Template Pesan';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
