<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Models\Export;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookEksporPage extends EditRecord implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Riwayat Ekspor';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-archive-box';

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

    public function getRelationManagers(): array
    {
        return [];
    }

    public function table(Table $table): Table
    {
        $bookId = $this->getRecord()->id;

        return $table
            ->query(fn (): Builder => Export::query()
                ->where(function ($q) use ($bookId) {
                    $q->whereJsonContains('filters->book_id', $bookId);
                })
                ->whereIn('type', ['kamus_rs', 'kamus_unit'])
                ->latest()
            )
            ->columns([
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'kamus_rs'   => 'Kamus RS',
                        'kamus_unit' => 'Kamus Unit',
                        default      => $state,
                    }),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('user.name')
                    ->label('Diterbitkan oleh'),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->emptyStateHeading('Belum ada ekspor untuk buku ini')
            ->emptyStateIcon('heroicon-o-archive-box');
    }
}
