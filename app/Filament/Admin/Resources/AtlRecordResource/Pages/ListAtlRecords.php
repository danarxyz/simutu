<?php

namespace App\Filament\Admin\Resources\AtlRecordResource\Pages;

use App\Filament\Admin\Resources\AtlRecordResource;
use Filament\Resources\Pages\ListRecords;

class ListAtlRecords extends ListRecords
{
    protected static string $resource = AtlRecordResource::class;

    protected ?string $subheading = 'Pantau analisa bulanan indikator tidak tercapai dari setiap unit.';

    protected function getHeaderActions(): array
    {
        return [];
    }
}
