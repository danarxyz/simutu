<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Pages;

use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class EditRevisionRequest extends EditRecord
{
    use HasOrderedFormActions;
    protected static string $resource = RevisionRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
