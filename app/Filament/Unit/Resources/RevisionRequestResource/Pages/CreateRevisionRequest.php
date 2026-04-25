<?php

namespace App\Filament\Unit\Resources\RevisionRequestResource\Pages;

use App\Filament\Unit\Resources\RevisionRequestResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateRevisionRequest extends CreateRecord
{
    protected static string $resource = RevisionRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = Auth::id();
        $data['status']  = 'pending';

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
