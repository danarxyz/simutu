<?php

namespace App\Filament\Admin\Resources\SignatureRoleResource\Pages;

use App\Filament\Admin\Resources\SignatureRoleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSignatureRoles extends ListRecords
{
    protected static string $resource = SignatureRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
