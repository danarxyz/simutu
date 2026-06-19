<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Enums\WaEventType;
use App\Filament\Admin\Resources\WaNotificationRuleResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Models\WaTemplate;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditWaNotificationRule extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = WaNotificationRuleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $template = $this->record->template;
        $data['event_type'] = $template?->event_type?->value;
        $data['body'] = $template?->body;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $data = WaNotificationRuleResource::buildJsonFields($data);

        $template = $record->template;
        $isExclusive = $template && $template->rules()->count() === 1;

        if ($isExclusive) {
            $template->update([
                'event_type' => WaEventType::from($data['event_type']),
                'body'       => $data['body'],
            ]);
        } else {
            $event = WaEventType::from($data['event_type']);
            $newTemplate = WaTemplate::create([
                'event_type'     => $event,
                'name'           => $event->label(),
                'body'           => $data['body'],
                'available_vars' => $event->availableVars(),
                'is_active'      => true,
            ]);
            $data['wa_template_id'] = $newTemplate->id;
        }

        unset($data['event_type'], $data['body']);
        $record->update($data);

        return $record;
    }
}
