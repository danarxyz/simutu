<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use App\Filament\Admin\Resources\IndicatorResource\RelationManagers\BookIndicatorsRelationManager;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;

class ViewIndicator extends ViewRecord
{
    protected static string $resource = IndicatorResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }

    public function getRelationManagers(): array
    {
        return [BookIndicatorsRelationManager::class];
    }
}
