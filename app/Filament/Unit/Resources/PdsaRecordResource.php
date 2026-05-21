<?php

namespace App\Filament\Unit\Resources;

use App\Enums\RecordStatus;
use App\Filament\Unit\Resources\PdsaRecordResource\Pages;
use App\Models\PdsaRecord;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class PdsaRecordResource extends Resource
{
    protected static ?string $model = PdsaRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $modelLabel = 'PDSA';

    protected static ?string $pluralModelLabel = 'Tugas PDSA';

    protected static ?string $navigationLabel = 'Tugas PDSA';

    protected static \UnitEnum|string|null $navigationGroup = 'Ruang Kerja Mutu';

    protected static ?int $navigationSort = 32;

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
            && in_array($record->status, [RecordStatus::Pending, RecordStatus::Returned]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['mapping.bookIndicator.indicator', 'submittedBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('status')->dehydrated(false),
            Hidden::make('admin_note')->dehydrated(false),
            \Filament\Schemas\Components\Section::make('Ada masukan dari admin')
                ->description(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('admin_note') ?: 'Admin mengembalikan PDSA ini. Silakan perbaiki sebelum menyimpan kembali.')
                ->icon('heroicon-m-exclamation-circle')
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('status') === RecordStatus::Returned)
                ->schema([]),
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
                TextColumn::make('mapping.unit.name')
                    ->label('Unit')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('mapping.bookIndicator.indicator.layer')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'nasional' => 'Nasional (INM)',
                        'prioritas_rs' => 'Prioritas RS',
                        'prioritas_unit' => 'Prioritas Unit',
                        'unit' => 'Unit',
                        default => $state ?? '-',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'nasional' => 'danger',
                        'prioritas_rs' => 'warning',
                        'prioritas_unit' => 'info',
                        default => 'gray',
                    })
                    ->toggleable(),
                TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->limit(40)
                    ->searchable()
                    ->tooltip(fn (PdsaRecord $r) => $r->mapping->bookIndicator->indicator->judul_indikator),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (PdsaRecord $r): string => "TW {$r->trigger_quarter} / {$r->trigger_year_start}")
                    ->toggleable(),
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
                        'pending'   => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed'  => 'Diverifikasi',
                        'returned'  => 'Ada masukan',
                        default     => $state,
                    })
                    ->description(fn (PdsaRecord $record): ?string => $record->status === RecordStatus::Returned && $record->admin_note ? str($record->admin_note)->limit(30) : null)
                    ->tooltip(fn (PdsaRecord $record): ?string => $record->status === RecordStatus::Returned && $record->admin_note ? $record->admin_note : null),
                TextColumn::make('submittedBy.name')
                    ->label('Oleh')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('submitted_at')
                    ->label('Disubmit')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->options(function () {
                        return Auth::user()?->units->pluck('name', 'id')->toArray() ?? [];
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['value'])) {
                            return $query;
                        }
                        return $query->whereHas('mapping', function ($q) use ($data) {
                            $q->where('unit_id', $data['value']);
                        });
                    }),
                SelectFilter::make('trigger_year_start')
                    ->label('Tahun')
                    ->options(function () {
                        $years = \App\Models\PdsaRecord::availableYears();
                        $currentYear = now()->year;
                        if (!isset($years[$currentYear])) $years[$currentYear] = $currentYear;
                        if (!isset($years[$currentYear - 1])) $years[$currentYear - 1] = $currentYear - 1;
                        krsort($years);
                        return $years;
                    })
                    ->default(function () {
                        $currentQuarter = ceil(now()->month / 3);
                        return $currentQuarter == 1 ? now()->year - 1 : now()->year;
                    }),
                SelectFilter::make('trigger_quarter')
                    ->label('Triwulan')
                    ->options([
                        1 => 'Triwulan 1',
                        2 => 'Triwulan 2',
                        3 => 'Triwulan 3',
                        4 => 'Triwulan 4',
                    ])
                    ->default(function () {
                        $currentQuarter = ceil(now()->month / 3);
                        return $currentQuarter == 1 ? 4 : $currentQuarter - 1;
                    }),
            ])
            ->emptyStateHeading('Tidak ada tugas PDSA')
            ->emptyStateDescription('PDSA akan muncul otomatis saat indikator tidak tercapai 3 triwulan berturut-turut.')
            ->emptyStateIcon('heroicon-o-document-check')
            ->recordActions([
                EditAction::make()
                    ->label(fn (PdsaRecord $r) => $r->status === RecordStatus::Returned ? 'Perbaiki' : 'Isi')
                    ->icon(fn (PdsaRecord $r) => $r->status === RecordStatus::Returned ? 'heroicon-m-exclamation-circle' : 'heroicon-m-pencil-square')
                    ->color(fn (PdsaRecord $r) => $r->status === RecordStatus::Returned ? 'warning' : 'primary')
                    ->visible(fn (PdsaRecord $r) => in_array($r->status, [RecordStatus::Pending, RecordStatus::Returned])),
                ViewAction::make()
                    ->modalHeading(fn (PdsaRecord $r) => "{$r->mapping->bookIndicator->indicator->judul_indikator} — TW {$r->trigger_quarter} / {$r->trigger_year_start}")
                    ->slideOver(),
            ])
            ->filtersTriggerAction(
                fn (\Filament\Actions\Action $action) => $action
                    ->button()
                    ->label('Filter Periode & Unit')
                    ->icon('heroicon-m-funnel')
            )
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\Section::make('Informasi')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('mapping.unit.name')->label('Unit'),
                    \Filament\Infolists\Components\TextEntry::make('mapping.bookIndicator.indicator.judul_indikator')->label('Indikator'),
                    \Filament\Infolists\Components\TextEntry::make('period_label')
                        ->label('Periode')
                        ->state(fn (PdsaRecord $r) => "TW {$r->trigger_quarter} / {$r->trigger_year_start}"),
                    \Filament\Infolists\Components\TextEntry::make('status')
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
                            'pending'   => 'Belum diisi',
                            'submitted' => 'Menunggu tinjauan',
                            'reviewed'  => 'Diverifikasi',
                            'returned'  => 'Ada masukan',
                            default     => $state,
                        }),
                    \Filament\Infolists\Components\TextEntry::make('admin_note')
                        ->label('Catatan Admin')
                        ->visible(fn (PdsaRecord $record) => $record->status === RecordStatus::Returned && filled($record->admin_note))
                        ->columnSpanFull()
                        ->color('danger'),
                    \Filament\Infolists\Components\TextEntry::make('submittedBy.name')->label('Disubmit Oleh')->placeholder('—'),
                    \Filament\Infolists\Components\TextEntry::make('submitted_at')->label('Waktu Submit')->dateTime('d/m/Y H:i')->placeholder('—'),
                ])->columns(3)->columnSpanFull(),
            \Filament\Schemas\Components\Section::make('Plan — Perencanaan')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('plan')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
            \Filament\Schemas\Components\Section::make('Do — Pelaksanaan')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('do_description')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
            \Filament\Schemas\Components\Section::make('Study — Evaluasi')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('study')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
            \Filament\Schemas\Components\Section::make('Act — Tindakan Lanjutan')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('action_taken')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPdsaRecords::route('/'),
            'edit'  => Pages\EditPdsaRecord::route('/{record}/edit'),
        ];
    }
}
