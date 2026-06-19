<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Enums\WaEventType;
use App\Filament\Admin\Resources\WaNotificationRuleResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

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

    protected function handleRecordCreation(array $data): Model
    {
        $data = WaNotificationRuleResource::buildJsonFields($data);

        $event = WaEventType::from($data['event_type']);
        $template = WaTemplate::create([
            'event_type'     => $event,
            'name'           => $event->label(),
            'body'           => $data['body'],
            'available_vars' => $event->availableVars(),
            'is_active'      => true,
        ]);

        unset($data['event_type'], $data['body']);
        $data['wa_template_id'] = $template->id;

        return WaNotificationRule::create($data);
    }
}
