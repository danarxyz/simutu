<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Livewire\KamusRsAssemblyPanel;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Livewire;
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
        return $schema->components([
            Livewire::make(KamusRsAssemblyPanel::class, fn () => ['bookId' => $this->getRecord()->id])
                ->key('kamus-rs-'.$this->getRecord()->id)
                ->columnSpanFull(),
        ]);
    }

    protected function getFormActions(): array
    {
        return [];
    }

    protected function getSavedNotification(): ?Notification
    {
        return null;
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
