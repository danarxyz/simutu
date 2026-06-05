<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PdsaRecordResource\Pages;
use App\Jobs\ExportPdsaPdfJob;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PdsaRecordResource extends Resource
{
    protected static ?string $model = PdsaRecord::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $modelLabel = 'PDSA';

    protected static ?string $pluralModelLabel = 'Pantau PDSA';

    protected static UnitEnum|string|null $navigationGroup = 'Tindak Lanjut Unit';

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
        return true; // admin + manajemen both may view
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
                    }),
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
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'pending'   => 'warning',
                        'submitted' => 'success',
                        'reviewed'  => 'info',
                        'returned'  => 'danger',
                        default     => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                        'pending'   => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed'  => 'Diverifikasi',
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
                    ->indicator('Status')
                    ->options([
                        'pending'   => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed'  => 'Diverifikasi',
                        'returned'  => 'Ada masukan',
                    ]),
                SelectFilter::make('trigger_year_start')
                    ->label('Tahun')
                    ->indicator('Tahun')
                    ->options(fn () => PdsaRecord::availableYears())
                    ->default((string) (now()->month <= 3 ? now()->year - 1 : now()->year)),
                SelectFilter::make('trigger_quarter')
                    ->label('Triwulan')
                    ->indicator('Triwulan')
                    ->options([
                        1 => 'TW 1 (Jan–Mar)',
                        2 => 'TW 2 (Apr–Jun)',
                        3 => 'TW 3 (Jul–Sep)',
                        4 => 'TW 4 (Okt–Des)',
                    ])
                    ->default((string) (((int) ceil(now()->month / 3) - 1) ?: 4)),
                SelectFilter::make('unit')
                    ->label('Unit')
                    ->indicator('Unit')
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
            ->emptyStateHeading('Tidak ada dokumen PDSA')
            ->emptyStateDescription('PDSA muncul otomatis saat unit mencapai threshold tidak tercapai selama 3 bulan berturut-turut.')
            ->emptyStateIcon('heroicon-o-document-check')
            ->recordActions([
                ViewAction::make()->label('Baca & Tinjau')->slideOver(),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter Periode & Unit')
                    ->icon('heroicon-m-funnel')
            )
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('export_pdf_bulk')
                        ->label('Cetak PDF Terpilih')
                        ->icon('heroicon-m-printer')
                        ->color('gray')
                        ->action(function (Collection $records) {
                            $reviewedIds = $records->where('status', 'reviewed')->pluck('id')->toArray();
                            
                            if (empty($reviewedIds)) {
                                Notification::make()
                                    ->title('Tidak ada dokumen yang dapat dicetak')
                                    ->body('Pilih setidaknya satu dokumen berstatus "Diverifikasi". Dokumen dengan status lain tidak akan dicetak.')
                                    ->duration(5000)->warning()
                                    ->send();
                                return;
                            }
                            
                            ExportPdsaPdfJob::dispatch(
                                auth()->id(),
                                $reviewedIds,
                                auth()->id()
                            );
                            
                            Notification::make()
                                ->title('Export PDSA diproses')
                                ->body(count($reviewedIds) . ' dokumen sedang di-generate. Notifikasi akan dikirim saat selesai.')
                                ->duration(4000)->info()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->orderByRaw("CASE status WHEN 'submitted' THEN 1 WHEN 'returned' THEN 2 WHEN 'pending' THEN 3 WHEN 'reviewed' THEN 4 ELSE 5 END")
                ->orderBy('created_at', 'desc')
            );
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
                        ->color(fn ($state) => match ($state?->value ?? $state) {
                            'pending'   => 'warning',
                            'submitted' => 'success',
                            'reviewed'  => 'info',
                            'returned'  => 'danger',
                            default     => 'gray',
                        })
                        ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                            'pending'   => 'Belum diisi',
                            'submitted' => 'Menunggu tinjauan',
                            'reviewed'  => 'Diverifikasi',
                            'returned'  => 'Ada masukan',
                            default     => $state,
                        }),
                    TextEntry::make('submittedBy.name')->label('Disubmit Oleh')->placeholder('—'),
                    TextEntry::make('submitted_at')->label('Waktu Submit')->dateTime('d/m/Y H:i')->placeholder('—'),
                ])->columns(3)->columnSpanFull(),
            Section::make('Plan — Perencanaan')
                ->schema([
                    TextEntry::make('plan')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
            Section::make('Do — Pelaksanaan')
                ->schema([
                    TextEntry::make('do_description')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
            Section::make('Study — Evaluasi')
                ->schema([
                    TextEntry::make('study')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
            Section::make('Act — Tindakan Lanjutan')
                ->schema([
                    TextEntry::make('action_taken')->hiddenLabel()->columnSpanFull()->placeholder('—'),
                ])->columnSpanFull(),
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
