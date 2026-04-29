<?php

namespace App\Filament\Unit\Resources;

use App\Filament\Unit\Resources\AtlRecordResource\Pages;
use App\Models\AtlRecord;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AtlRecordResource extends Resource
{
    protected static ?string $model = AtlRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $modelLabel = 'Catatan Analisa';

    protected static ?string $pluralModelLabel = 'Catatan Analisa Saya';

    protected static ?string $navigationLabel = 'Catatan Analisa';

    protected static \UnitEnum|string|null $navigationGroup = 'Evaluasi';

    protected static ?int $navigationSort = 6;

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
        return (Auth::user()?->hasRole('unit_manager') ?? false)
            && in_array($record->status, ['pending', 'returned']);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $unitIds = Auth::user()->units->pluck('id');

        return parent::getEloquentQuery()
            ->whereHas('mapping', fn (Builder $q) => $q->whereIn('unit_id', $unitIds))
            ->with(['mapping.bookIndicator.indicator', 'submittedBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('root_cause')
                ->label('Menurut kamu, apa yang menyebabkan ini?')
                ->required()
                ->rows(4),
            Textarea::make('action_plan')
                ->label('Langkah perbaikannya?')
                ->required()
                ->rows(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->limit(45)
                    ->searchable(),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (AtlRecord $r): string => sprintf('%02d/%04d', $r->period_month, $r->period_year)),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending'   => 'warning',
                        'submitted' => 'success',
                        'reviewed'  => 'info',
                        'returned'  => 'danger',
                        default     => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'pending'   => 'Menunggu analisa',
                        'submitted' => 'Sudah diisi',
                        'reviewed'  => 'Diverifikasi ✓',
                        'returned'  => 'Ada masukan',
                        default     => $state,
                    }),
                TextColumn::make('submitted_at')
                    ->label('Diisi pada')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()->modalHeading('Perbarui analisamu'),
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Indikator')
                ->schema([
                    TextEntry::make('mapping.bookIndicator.indicator.judul_indikator')->label('Judul Indikator'),
                    TextEntry::make('period_label')
                        ->label('Periode')
                        ->state(fn (AtlRecord $r) => sprintf('%02d/%04d', $r->period_month, $r->period_year)),
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->color(fn (string $state) => match ($state) {
                            'pending'   => 'warning',
                            'submitted' => 'success',
                            'reviewed'  => 'info',
                            'returned'  => 'danger',
                            default     => 'gray',
                        })
                        ->formatStateUsing(fn (string $state) => match ($state) {
                            'pending'   => 'Menunggu analisa',
                            'submitted' => 'Sudah diisi',
                            'reviewed'  => 'Diverifikasi ✓',
                            'returned'  => 'Ada masukan',
                            default     => $state,
                        }),
                ])->columns(3),
            Section::make('Apa yang terjadi?')
                ->schema([
                    TextEntry::make('root_cause')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ]),
            Section::make('Rencana ke depan')
                ->schema([
                    TextEntry::make('action_plan')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAtlRecords::route('/'),
        ];
    }
}
