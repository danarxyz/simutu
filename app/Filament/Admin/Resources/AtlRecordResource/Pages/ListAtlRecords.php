<?php

namespace App\Filament\Admin\Resources\AtlRecordResource\Pages;

use App\Filament\Admin\Resources\AtlRecordResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAtlRecords extends ListRecords
{
    protected static string $resource = AtlRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
