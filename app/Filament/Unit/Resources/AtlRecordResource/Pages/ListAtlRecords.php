<?php

namespace App\Filament\Unit\Resources\AtlRecordResource\Pages;

use App\Filament\Unit\Resources\AtlRecordResource;
use Filament\Resources\Pages\ListRecords;

class ListAtlRecords extends ListRecords
{
    protected static string $resource = AtlRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
