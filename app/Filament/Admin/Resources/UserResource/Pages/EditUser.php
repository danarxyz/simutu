<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), ForceDeleteAction::make(), RestoreAction::make()];
    }

    protected function afterSave(): void
    {
        if (array_key_exists('roles', $this->data)) {
            $this->record->syncRoles($this->data['roles'] ?? []);
        }
        if (array_key_exists('units', $this->data)) {
            $this->record->units()->sync($this->data['units'] ?? []);
        }
    }
}
