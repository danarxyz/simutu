<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWaTemplates extends ListRecords
{
    protected static string $resource = WaTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah Template')];
    }
}
