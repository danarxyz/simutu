<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWaNotificationRule extends CreateRecord
{
    protected static string $resource = WaNotificationRuleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return WaNotificationRuleResource::buildJsonFields($data);
    }
}
