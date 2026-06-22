<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

class KamusUnitPage extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Kamus Unit';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-office';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
