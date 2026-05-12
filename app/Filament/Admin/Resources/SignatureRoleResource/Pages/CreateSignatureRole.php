<?php

namespace App\Filament\Admin\Resources\SignatureRoleResource\Pages;

use App\Filament\Admin\Resources\SignatureRoleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSignatureRole extends CreateRecord
{
    protected static string $resource = SignatureRoleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['active_since'] = now();
        return $data;
    }
}
