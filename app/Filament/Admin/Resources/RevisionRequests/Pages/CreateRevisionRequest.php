<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Pages;

use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRevisionRequest extends CreateRecord
{
    protected static string $resource = RevisionRequestResource::class;
}
