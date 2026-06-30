<?php

namespace App\Filament\Unit\Resources\RevisionRequestResource\Pages;

use App\Filament\Unit\Resources\RevisionRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListRevisionRequests extends ListRecords
{
    protected static string $resource = RevisionRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make()->label('Ajukan Buka Periode'),
        ];
    }
}
