<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Pages;

use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRevisionRequests extends ListRecords
{
    protected static string $resource = RevisionRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
