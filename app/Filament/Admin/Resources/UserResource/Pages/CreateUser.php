<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['auth_provider'] = 'local';

        return $data;
    }

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Pengguna';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterCreate(): void
    {
        if (! empty($this->data['roles'])) {
            $this->record->syncRoles($this->data['roles']);
        }
        if (! empty($this->data['units'])) {
            $this->record->units()->sync($this->data['units']);
        }
    }
}
