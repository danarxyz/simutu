<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Enums\WaEventType;
use App\Filament\Admin\Resources\WaNotificationRuleResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Models\WaTemplate;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditWaNotificationRule extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = WaNotificationRuleResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['event_type'] = $this->record->template?->event_type?->value;
        $data['body']       = $this->record->template?->body;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $templateData = Arr::only($data, ['event_type', 'body']);
        $ruleData     = $this->buildRuleData($data);

        if ($record->template->rules()->count() > 1) {
            $newTemplate = WaTemplate::create([
                'name'       => WaEventType::from($templateData['event_type'])->label() . ' - ' . now()->format('YmdHis'),
                'event_type' => $templateData['event_type'],
                'body'       => $templateData['body'],
                'is_active'  => true,
            ]);
            $record->update(['wa_template_id' => $newTemplate->id]);
        } else {
            $record->template->update($templateData);
        }

        $record->update($ruleData);

        return $record;
    }

    protected function buildRuleData(array $data): array
    {
        $ruleData = Arr::except($data, [
            'event_type', 'body',
            'recipients_type', 'recipients_roles',
            'timing_offset_days', 'timing_time',
            'conditions_only_incomplete',
        ]);

        $ruleData['recipients'] = ['type' => $data['recipients_type'] ?? 'pic'];
        if (($data['recipients_type'] ?? '') === 'role') {
            $ruleData['recipients']['roles'] = $data['recipients_roles'] ?? [];
        }

        $ruleData['timing'] = null;
        if (filled($data['timing_offset_days'] ?? null)) {
            $ruleData['timing'] = [
                'offset_days' => -abs((int) $data['timing_offset_days']),
                'time'        => $data['timing_time'] ?? '08:00',
            ];
        }

        $ruleData['conditions'] = null;
        if (! empty($data['conditions_only_incomplete'])) {
            $ruleData['conditions'] = ['only_incomplete' => true];
        }

        return $ruleData;
    }
}
