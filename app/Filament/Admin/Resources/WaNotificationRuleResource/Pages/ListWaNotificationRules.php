<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWaNotificationRules extends ListRecords
{
    protected static string $resource = WaNotificationRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah Aturan')];
    }
}
