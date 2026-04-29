<?php

namespace App\Filament\Unit\Resources;

use App\Filament\Unit\Resources\PdsaRecordResource\Pages;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class PdsaRecordResource extends Resource
{
    protected static ?string $model = PdsaRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $modelLabel = 'PDSA';

    protected static ?string $pluralModelLabel = 'Dokumen PDSA';

    protected static ?string $navigationLabel = 'Dokumen PDSA';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->hasRole('unit_manager') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return (Auth::user()?->hasRole('unit_manager') ?? false) && $record->status === 'pending';
    }

    public static function getEloquentQuery(): Builder
    {
        $unitIds = Auth::user()->units->pluck('id');

        return parent::getEloquentQuery()
            ->withoutGlobalScopes([UnitScope::class])
            ->with(['mapping.bookIndicator.indicator'])
            ->whereHas('mapping', fn (Builder $q) => $q->whereIn('unit_id', $unitIds));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('plan')
                ->label('Plan (Rencana)')
                ->rows(6)
                ->columnSpanFull(),
            Textarea::make('do_description')
                ->label('Do (Pelaksanaan)')
                ->rows(6)
                ->columnSpanFull(),
            Textarea::make('study')
                ->label('Study (Evaluasi)')
                ->rows(6)
                ->columnSpanFull(),
            Textarea::make('action_taken')
                ->label('Act (Tindakan Lanjutan)')
                ->rows(6)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->limit(40)
                    ->searchable(),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (PdsaRecord $r): string => "TW {$r->trigger_quarter} / {$r->trigger_year_start}"),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending'   => 'warning',
                        'submitted' => 'success',
                        default     => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'pending'   => 'Menunggu pengisian',
                        'submitted' => 'Sudah diisi',
                        default     => $state,
                    }),
                TextColumn::make('submitted_at')
                    ->label('Disubmit')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (PdsaRecord $r) => $r->status === 'pending'),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPdsaRecords::route('/'),
            'edit'  => Pages\EditPdsaRecord::route('/{record}/edit'),
        ];
    }
}
