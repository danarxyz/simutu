<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Resources\Pages\EditRecord;

class EditWaNotificationRule extends EditRecord
{
    protected static string $resource = WaNotificationRuleResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return WaNotificationRuleResource::buildJsonFields($data);
    }
}
