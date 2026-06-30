<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Pages;

use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use Filament\Resources\Pages\CreateRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class CreateRevisionRequest extends CreateRecord
{
    use HasOrderedFormActions;
    protected static string $resource = RevisionRequestResource::class;

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
