<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Jobs\ProcessSignatureImageJob;
use Filament\Resources\Pages\CreateRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class CreateUser extends CreateRecord
{
    use HasOrderedFormActions;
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
            $this->record->syncRoles([$this->data['roles']]);
        }
        if (! empty($this->data['units'])) {
            $this->record->units()->sync($this->data['units']);
        }
        if ($this->record->signature_path) {
            ProcessSignatureImageJob::dispatch($this->record->id)->onQueue('default');
        }
    }
}
