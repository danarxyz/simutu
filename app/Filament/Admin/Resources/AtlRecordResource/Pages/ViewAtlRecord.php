<?php

namespace App\Filament\Admin\Resources\AtlRecordResource\Pages;

use App\Filament\Admin\Resources\AtlRecordResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewAtlRecord extends ViewRecord
{
    protected static string $resource = AtlRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
