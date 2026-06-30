<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Filament\Concerns\HasOrderedFormActions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;

class CreateBook extends CreateRecord
{
    use HasOrderedFormActions;

    protected static string $resource = BookResource::class;

    protected static bool $canCreateAnother = false;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
