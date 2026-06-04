<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class EditWaNotificationRule extends EditRecord
{
    use HasOrderedFormActions;
    protected static string $resource = WaNotificationRuleResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return WaNotificationRuleResource::buildJsonFields($data);
    }
}
