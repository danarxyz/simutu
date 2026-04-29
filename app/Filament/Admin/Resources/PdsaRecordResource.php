<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PdsaRecordResource\Pages;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use Filament\Tables\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PdsaRecordResource extends Resource
{
    protected static ?string $model = PdsaRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $modelLabel = 'PDSA';

    protected static ?string $pluralModelLabel = 'Bank PDSA';

    protected static \UnitEnum|string|null $navigationGroup = 'Tindak Lanjut Unit';

    protected static ?int $navigationSort = 11;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return true; // admin + direktur both may view
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([UnitScope::class])
            ->with(['mapping.bookIndicator.indicator', 'mapping.unit', 'submittedBy']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('mapping.unit.name')
                    ->label('Unit')
                    ->searchable(),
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
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(['pending' => 'Menunggu pengisian', 'submitted' => 'Sudah diisi']),
                SelectFilter::make('trigger_year_start')
                    ->label('Tahun')
                    ->options(fn () => PdsaRecord::withoutGlobalScopes([UnitScope::class])
                        ->distinct()
                        ->orderByDesc('trigger_year_start')
                        ->pluck('trigger_year_start', 'trigger_year_start')
                        ->toArray()
                    ),
                SelectFilter::make('unit')
                    ->label('Unit')
                    ->options(fn () => Unit::orderBy('name')->pluck('name', 'id')->toArray())
                    ->query(fn (Builder $query, array $data) =>
                        $query->when(
                            $data['value'] ?? null,
                            fn (Builder $q, $unitId) => $q->whereHas(
                                'mapping',
                                fn (Builder $q2) => $q2->where('unit_id', $unitId)
                            )
                        )
                    ),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi')
                ->schema([
                    TextEntry::make('mapping.unit.name')->label('Unit'),
                    TextEntry::make('mapping.bookIndicator.indicator.judul_indikator')->label('Indikator'),
                    TextEntry::make('period_label')
                        ->label('Periode')
                        ->state(fn (PdsaRecord $r) => "TW {$r->trigger_quarter} / {$r->trigger_year_start}"),
                    TextEntry::make('status')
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
                    TextEntry::make('submittedBy.name')->label('Disubmit Oleh')->placeholder('—'),
                    TextEntry::make('submitted_at')->label('Waktu Submit')->dateTime('d/m/Y H:i')->placeholder('—'),
                ])->columns(2),
            Section::make('Plan — Perencanaan')
                ->schema([
                    TextEntry::make('plan')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ]),
            Section::make('Do — Pelaksanaan')
                ->schema([
                    TextEntry::make('do_description')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ]),
            Section::make('Study — Evaluasi')
                ->schema([
                    TextEntry::make('study')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ]),
            Section::make('Act — Tindakan Lanjutan')
                ->schema([
                    TextEntry::make('action_taken')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPdsaRecords::route('/'),
            'view'  => Pages\ViewPdsaRecord::route('/{record}'),
        ];
    }
}
