<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Livewire\PemetaanMatrix;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

class BookMatrixPage extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Matrix Pemetaan';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-table-cells';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Livewire::make(PemetaanMatrix::class, fn () => ['bookId' => $this->getRecord()->id])
                ->key('pemetaan-matrix-'.$this->getRecord()->id)
                ->columnSpanFull(),
        ]);
    }

    protected function getFormActions(): array
    {
        return [];
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
