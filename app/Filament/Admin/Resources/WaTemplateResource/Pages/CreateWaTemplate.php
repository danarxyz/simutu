<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWaTemplate extends CreateRecord
{
    protected static string $resource = WaTemplateResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
