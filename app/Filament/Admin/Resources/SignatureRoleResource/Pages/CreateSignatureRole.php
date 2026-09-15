<?php

namespace App\Filament\Admin\Resources\SignatureRoleResource\Pages;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Models\SignatureRole;
use Filament\Resources\Pages\CreateRecord;

class CreateSignatureRole extends CreateRecord
{
    use HasOrderedFormActions;

    protected static string $resource = SignatureRoleResource::class;

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['active_since'] = now();
        // Urutan mengikuti posisi peran di PDF, bukan diinput manual.
        $data['sort_order'] = SignatureRole::ROLES[$data['slot']]['sort_order'] ?? 0;

        return $data;
    }
}
