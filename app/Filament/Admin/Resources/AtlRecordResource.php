<?php

namespace App\Filament\Admin\Resources;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Filament\Admin\Resources\AtlRecordResource\Pages;
use App\Models\AtlRecord;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Unit;
use App\Services\LaporanService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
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

    protected static ?string $modelLabel = 'Analisa Bulanan';

    protected static ?string $pluralModelLabel = 'Pantau Analisa';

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
            ->withoutGlobalScopes([MappingUnitScope::class])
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
                    ->state(fn (AtlRecord $r): string => sprintf('%02d/%04d', $r->period_month, $r->period_year)),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'pending' => 'warning',
                        'submitted' => 'info',
                        'reviewed' => 'success',
                        'returned' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                        'pending' => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed' => 'Diverifikasi',
                        'returned' => 'Ada masukan',
                        default => $state,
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
                        'pending' => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed' => 'Diverifikasi',
                        'returned' => 'Ada masukan',
                    ]),
                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->indicator('Tahun')
                    ->options(fn () => AtlRecord::withoutGlobalScopes([MappingUnitScope::class])
                        ->distinct()
                        ->orderByDesc('period_year')
                        ->pluck('period_year', 'period_year')
                        ->toArray()
                    )
                    ->default((string) now()->subMonth()->year),
                SelectFilter::make('period_month')
                    ->label('Bulan')
                    ->indicator('Bulan')
                    ->options(collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F')])->all())
                    ->default((string) now()->subMonth()->month),
                SelectFilter::make('unit')
                    ->label('Unit')
                    ->indicator('Unit')
                    ->options(fn () => Unit::orderBy('name')->pluck('name', 'id')->toArray())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $unitId) => $q->whereHas(
                            'mapping',
                            fn (Builder $q2) => $q2->where('unit_id', $unitId)
                        )
                    )
                    ),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter Periode & Unit')
                    ->icon('heroicon-m-funnel')
            )
            ->emptyStateHeading('Tidak ada catatan ATL')
            ->emptyStateDescription('ATL muncul otomatis saat indikator unit tidak tercapai pada bulan berjalan.')
            ->emptyStateIcon('heroicon-o-exclamation-triangle')
            ->recordActions([
                ViewAction::make()->label('Baca & Tinjau'),
            ])
            ->toolbarActions([])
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
                        ->state(fn (AtlRecord $r) => Carbon::createFromDate($r->period_year, $r->period_month, 1)->locale('id')->isoFormat('MMMM YYYY')),
                    TextEntry::make('status')
                        ->label('Status ATL')
                        ->badge()
                        ->color(fn ($state) => match ($state?->value ?? $state) {
                            'pending' => 'warning',
                            'submitted' => 'success',
                            'reviewed' => 'info',
                            'returned' => 'danger',
                            default => 'gray',
                        })
                        ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                            'pending' => 'Belum diisi',
                            'submitted' => 'Menunggu tinjauan',
                            'reviewed' => 'Diverifikasi',
                            'returned' => 'Ada masukan',
                            default => $state,
                        }),
                    TextEntry::make('submittedBy.name')->label('Diisi oleh')->placeholder('—'),
                    TextEntry::make('submitted_at')->label('Diisi pada')->dateTime('d/m/Y H:i')->placeholder('—'),
                ])->columns(3),
            Section::make('Kenapa ATL ini dibuat?')
                ->description('Capaian indikator pada bulan tersebut')
                ->schema([
                    TextEntry::make('target')
                        ->label('Target')
                        ->state(function (AtlRecord $r): string {
                            $snapshot = $r->mapping?->bookIndicator?->snapshot_data ?? [];
                            $target = $snapshot['target_pencapaian'] ?? null;
                            $type = $snapshot['target_type'] ?? 'maximize';
                            if ($target === null) {
                                return '—';
                            }

                            return SatuanPengukur::Persentase->targetLabel((float) $target, TargetType::tryFrom((string) $type) ?? TargetType::Maximize);
                        }),
                    TextEntry::make('capaian')
                        ->label('Capaian bulan itu')
                        ->state(function (AtlRecord $r): string {
                            $capaian = app(LaporanService::class)
                                ->getCapaianBulanan($r->mapping_id, $r->period_year, $r->period_month);
                            $persen = $capaian['capaian_persen'];

                            return $persen !== null ? "{$persen}%" : '—';
                        }),
                    TextEntry::make('capaian_status')
                        ->label('Hasil')
                        ->state(fn (): string => 'Tidak Tercapai')
                        ->badge()
                        ->color('danger'),
                ])->columns(3),
            Section::make('Apa yang terjadi?')
                ->schema([
                    TextEntry::make('root_cause')->hiddenLabel()->columnSpanFull()->placeholder('Belum diisi.'),
                ]),
            Section::make('Rencana ke depan')
                ->schema([
                    TextEntry::make('action_plan')->hiddenLabel()->columnSpanFull()->placeholder('Belum diisi.'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAtlRecords::route('/'),
            'view' => Pages\ViewAtlRecord::route('/{record}'),
        ];
    }
}
