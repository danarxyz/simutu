<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

class KamusRsPage extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Kamus RS';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-book-open';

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
