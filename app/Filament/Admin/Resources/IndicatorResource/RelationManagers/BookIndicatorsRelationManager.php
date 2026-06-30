<?php

namespace App\Filament\Admin\Resources\IndicatorResource\RelationManagers;

use App\Filament\Admin\Resources\BookResource;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BookIndicatorsRelationManager extends RelationManager
{
    protected static string $relationship = 'bookIndicators';

    protected static ?string $title = 'Pemetaan Buku & Unit';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('book.year')
                    ->label('Tahun')
                    ->sortable(),
                TextColumn::make('book.title')
                    ->label('Buku')
                    ->limit(40),
                TextColumn::make('units')
                    ->label('Unit Dipetakan')
                    ->state(function (BookIndicator $record): string {
                        $units = IndicatorUnitMapping::withoutGlobalScopes()
                            ->where('book_indicator_id', $record->id)
                            ->with('unit')
                            ->get()
                            ->pluck('unit.name')
                            ->filter()
                            ->join(', ');
                        return $units ?: '—';
                    })
                    ->wrap(),
                TextColumn::make('mappings_count')
                    ->label('Jml Unit')
                    ->state(fn (BookIndicator $record): int =>
                        IndicatorUnitMapping::withoutGlobalScopes()
                            ->where('book_indicator_id', $record->id)
                            ->count()
                    )
                    ->formatStateUsing(fn (int $state): string => $state . ' unit'),
            ])
            ->defaultSort('book.year', 'desc')
            ->recordActions([
                Action::make('kelolaDiBuku')
                    ->label('Kelola di Buku')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('primary')
                    ->url(fn (BookIndicator $record): string =>
                        BookResource::getUrl('edit', ['record' => $record->book_id])
                    )
                    ->openUrlInNewTab(),
            ])
            ->headerActions([])
            ->toolbarActions([]);
    }
}
