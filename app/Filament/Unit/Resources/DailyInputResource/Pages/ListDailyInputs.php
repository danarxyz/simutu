<?php

namespace App\Filament\Unit\Resources\DailyInputResource\Pages;

use App\Filament\Unit\Resources\DailyInputResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDailyInputs extends ListRecords
{
    protected static string $resource = DailyInputResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Input Baru')];
    }
}
