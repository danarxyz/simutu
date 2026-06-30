<?php

namespace App\Filament\Admin\Resources\PdsaRecordResource\Pages;

use App\Filament\Admin\Resources\PdsaRecordResource;
use Filament\Resources\Pages\ListRecords;

class ListPdsaRecords extends ListRecords
{
    protected static string $resource = PdsaRecordResource::class;

    protected ?string $subheading = 'Pantau dokumen PDSA triwulanan dan berikan tinjauan ke unit.';

    protected function getHeaderActions(): array
    {
        return [];
    }
}
