<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AtlRecordResource\Pages;
use App\Models\AtlRecord;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AtlRecordResource extends Resource
{
    protected static ?string $model = AtlRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $modelLabel = 'Analisa & Tindak Lanjut';

    protected static ?string $pluralModelLabel = 'Pantau Analisa Unit';

    protected static \UnitEnum|string|null $navigationGroup = 'Tindak Lanjut Unit';

    protected static ?int $navigationSort = 10;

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
        return true;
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
                    ->state(fn (AtlRecord $r): string => sprintf("%02d/%04d", $r->period_month, $r->period_year)),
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
                    ->label('Disubmit')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending'   => 'Menunggu analisa',
                        'submitted' => 'Sudah diisi',
                        'reviewed'  => 'Diverifikasi ✓',
                        'returned'  => 'Ada masukan',
                    ]),
                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->options(fn () => AtlRecord::withoutGlobalScopes([UnitScope::class])
                        ->distinct()
                        ->orderByDesc('period_year')
                        ->pluck('period_year', 'period_year')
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
            ->recordActions([
                Action::make('review')
                    ->label('Tinjau')
                    ->icon('heroicon-m-check-badge')
                    ->color('primary')
                    ->visible(fn (AtlRecord $r) => $r->status === 'submitted')
                    ->form([
                        Select::make('status')
                            ->label('Keputusanmu?')
                            ->options([
                                'reviewed' => 'Analisa sudah baik ✓',
                                'returned' => 'Ada yang perlu diperbaiki',
                            ])
                            ->required(),
                    ])
                    ->action(function (AtlRecord $record, array $data) {
                        $record->update(['status' => $data['status']]);
                        \Filament\Notifications\Notification::make()
                            ->title('Catatan berhasil diberikan!')
                            ->success()
                            ->send();
                    }),
                ViewAction::make(),
            ])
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
                        ->state(fn (AtlRecord $r) => sprintf("%02d/%04d", $r->period_month, $r->period_year)),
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
                    TextEntry::make('submittedBy.name')->label('Disubmit Oleh')->placeholder('—'),
                    TextEntry::make('submitted_at')->label('Waktu Submit')->dateTime('d/m/Y H:i')->placeholder('—'),
                ])->columns(2),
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
            'view'  => Pages\ViewAtlRecord::route('/{record}'),
        ];
    }
}
