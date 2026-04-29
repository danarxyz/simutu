<?php

namespace App\Filament\Admin\Resources\PdsaRecordResource\Pages;

use App\Filament\Admin\Resources\PdsaRecordResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPdsaRecord extends ViewRecord
{
    protected static string $resource = PdsaRecordResource::class;

    protected function getHeaderActions(): array
    {
        return []; // Read-only — no edit
    }
}
