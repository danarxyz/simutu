<?php

namespace App\Filament\Admin\Resources\SignatureRoleResource\Pages;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Filament\Concerns\HasOrderedFormActions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSignatureRole extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = SignatureRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Only update active_since when user_id changes
        $original = $this->record->user_id;
        if (isset($data['user_id']) && (int) $data['user_id'] !== (int) $original) {
            $data['active_since'] = now();
        }

        return $data;
    }
}
