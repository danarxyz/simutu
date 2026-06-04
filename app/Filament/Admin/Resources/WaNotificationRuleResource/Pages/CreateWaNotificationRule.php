<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Resources\Pages\CreateRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class CreateWaNotificationRule extends CreateRecord
{
    use HasOrderedFormActions;
    protected static string $resource = WaNotificationRuleResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Aturan Pengiriman';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return WaNotificationRuleResource::buildJsonFields($data);
    }
}
