<?php

namespace App\Filament\Admin\Resources\UnitResource\RelationManagers;

use App\Enums\BookStatus;
use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class IndicatorMappingsRelationManager extends RelationManager
{
    /** Hanya admin yang mengubah pemetaan; diperiksa di setiap request. */
    private static function canManage(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected static string $relationship = 'mappings';

    protected static ?string $title = 'Pemetaan Indikator';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->getBookScopedQuery())
            ->columns([
                TextColumn::make('bookIndicator.indicator.judul_indikator')
                    ->label('Judul Indikator')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('bookIndicator.indicator.layer')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'nasional' => 'INM',
                        'prioritas_rs' => 'IMP-RS',
                        'prioritas_unit' => 'IMP-Unit',
                        default => 'IM-Unit',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'nasional' => 'danger',
                        'prioritas_rs' => 'warning',
                        'prioritas_unit' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('bookIndicator.indicator.target_pencapaian')
                    ->label('Target')
                    ->formatStateUsing(function ($state, IndicatorUnitMapping $record): string {
                        if ($state === null) {
                            return '—';
                        }
                        $type = $record->bookIndicator->indicator->target_type;
                        $prefix = (TargetType::tryFrom((string) $type) ?? TargetType::Maximize)->symbolFor((float) $state);
                        $val = rtrim(rtrim(number_format((float) $state, 2, '.', ''), '0'), '.');

                        return "{$prefix} {$val}%";
                    })
                    ->placeholder('—'),
                TextColumn::make('bookIndicator.indicator.satuan_pengukur')
                    ->label('Satuan')
                    ->placeholder('—'),
                TextColumn::make('bookIndicator.indicator.dimensi_mutu')
                    ->label('Dimensi Mutu')
                    ->placeholder('—'),
                TextColumn::make('bookIndicator.indicator.penanggung_jawab')
                    ->label('Penanggung Jawab')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('layer')
                    ->label('Kategori')
                    ->options([
                        'nasional' => 'INM',
                        'prioritas_rs' => 'IMP-RS',
                        'prioritas_unit' => 'IMP-Unit',
                        'unit' => 'IM-Unit',
                    ])
                    ->query(fn (Builder $query, array $data) => $data['value']
                        ? $query->whereHas('bookIndicator.indicator', fn ($q) => $q->where('layer', $data['value']))
                        : $query
                    ),
            ])
            ->headerActions([
                Action::make('addIndicator')
                    ->authorize(fn (): bool => self::canManage())
                    ->label('Tambah Indikator')
                    ->icon('heroicon-o-plus')
                    ->slideOver()
                    ->modalWidth(Width::Large)
                    ->form([
                        TextInput::make('search')
                            ->label('Cari Indikator')
                            ->placeholder('Ketik nama indikator...')
                            ->live(debounce: 300)
                            ->nullable()
                            ->suffixAction(
                                Action::make('clear')
                                    ->icon('heroicon-m-x-mark')
                                    ->visible(fn (Get $get): bool => filled($get('search')))
                                    ->action(fn (Set $set) => $set('search', null))
                            ),
                        ToggleButtons::make('layer_filter')
                            ->label('Filter Kategori')
                            ->options([
                                'nasional' => 'INM',
                                'prioritas_rs' => 'IMP-RS',
                                'prioritas_unit' => 'IMP-Unit',
                                'unit' => 'IM-Unit',
                            ])
                            ->colors([
                                'nasional' => 'danger',
                                'prioritas_rs' => 'warning',
                                'prioritas_unit' => 'info',
                                'unit' => 'gray',
                            ])
                            ->inline()
                            ->live()
                            ->nullable(),
                        CheckboxList::make('indicator_ids')
                            ->label('Daftar Indikator')
                            ->options(fn (Get $get) => $this->getAvailableOptions($get('layer_filter'), $get('search')))
                            ->descriptions(fn (Get $get) => $this->getAvailableDescriptions($get('layer_filter'), $get('search')))
                            ->bulkToggleable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $activeBook = $this->getActiveBook();
                        if (! $activeBook) {
                            return;
                        }

                        $unit = $this->getOwnerRecord();

                        foreach ($data['indicator_ids'] as $indicatorId) {
                            $indicator = Indicator::findOrFail($indicatorId);

                            $bookIndicator = BookIndicator::firstOrCreate(
                                ['book_id' => $activeBook->id, 'indicator_id' => $indicatorId],
                                ['snapshot_data' => $indicator->toArray()],
                            );

                            IndicatorUnitMapping::firstOrCreate([
                                'book_indicator_id' => $bookIndicator->id,
                                'unit_id' => $unit->id,
                            ]);
                        }

                        $managers = User::role('penanggungjawab_unit')
                            ->whereHas('units', fn ($q) => $q->where('units.id', $unit->id))
                            ->get();

                        if ($managers->isNotEmpty()) {
                            Notification::make()
                                ->title('Indikator Baru Dipetakan')
                                ->body(count($data['indicator_ids']).' indikator baru dipetakan ke unit '.$unit->name.'.')
                                ->actions([
                                    Action::make('lihat')
                                        ->label('Lihat ATL')
                                        ->url(url('/unit/resources/atl-records')),
                                ])
                                ->sendToDatabase($managers);
                        }

                        Notification::make()
                            ->title(count($data['indicator_ids']).' indikator berhasil dipetakan')
                            ->duration(3000)->success()->send();
                    }),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->authorize(fn (): bool => self::canManage())
                    ->label('Hapus dari Unit')
                    ->before(function (IndicatorUnitMapping $record, DeleteAction $action): void {
                        if ($record->dailyInputs()->exists()) {
                            Notification::make()
                                ->title('Tidak dapat dihapus dari pemetaan')
                                ->body('Unit ini sudah mengisi data harian untuk indikator ini. Hapus data harian terlebih dahulu jika ingin memisahkan.')
                                ->persistent()->danger()->send();
                            $action->cancel();
                        }
                    }),
            ])
            ->emptyStateHeading('Belum ada indikator dipetakan')
            ->emptyStateDescription('Klik "Tambah Indikator" untuk memilih dari kamus indikator aktif.')
            ->emptyStateIcon('heroicon-o-squares-2x2');
    }

    private function getActiveBook(): ?Book
    {
        return Book::where('status', BookStatus::Active)->first()
            ?? Book::orderByDesc('year')->first();
    }

    private function getBookScopedQuery(): Builder
    {
        $book = $this->getActiveBook();

        return IndicatorUnitMapping::withoutGlobalScopes()
            ->with(['bookIndicator.indicator'])
            ->where('unit_id', $this->getOwnerRecord()->id)
            ->when($book, fn ($q) => $q->whereHas('bookIndicator', fn ($q2) => $q2->where('book_id', $book->id)));
    }

    private function getAvailableIndicators(?string $layerFilter, ?string $search = null): Collection
    {
        $book = $this->getActiveBook();
        if (! $book) {
            return collect();
        }

        $mappedIds = $this->getMappedIndicatorIds($book->id);

        return Indicator::where('is_active', true)
            ->whereNotIn('id', $mappedIds)
            ->when($layerFilter, fn ($q) => $q->where('layer', $layerFilter))
            ->when($search, fn ($q) => $q->where('judul_indikator', 'ilike', "%{$search}%"))
            ->orderBy('judul_indikator')
            ->get();
    }

    private function getAvailableOptions(?string $layerFilter = null, ?string $search = null): array
    {
        return $this->getAvailableIndicators($layerFilter, $search)
            ->mapWithKeys(function (Indicator $ind): array {
                $layer = match ($ind->layer) {
                    'nasional' => 'INM',
                    'prioritas_rs' => 'IMP-RS',
                    'prioritas_unit' => 'IMP-Unit',
                    default => 'IM-Unit',
                };

                return [$ind->id => "[{$layer}] {$ind->judul_indikator}"];
            })
            ->toArray();
    }

    private function getAvailableDescriptions(?string $layerFilter = null, ?string $search = null): array
    {
        return $this->getAvailableIndicators($layerFilter, $search)
            ->mapWithKeys(function (Indicator $ind): array {
                $target = $ind->target_pencapaian !== null
                    ? SatuanPengukur::Persentase->targetLabel((float) $ind->target_pencapaian, TargetType::tryFrom((string) $ind->target_type) ?? TargetType::Maximize)
                    : '—';
                $satuan = $ind->satuan_pengukur ? " · {$ind->satuan_pengukur}" : '';

                return [$ind->id => "{$target}{$satuan}"];
            })
            ->toArray();
    }

    private function getMappedIndicatorIds(int $bookId): array
    {
        return IndicatorUnitMapping::withoutGlobalScopes()
            ->where('unit_id', $this->getOwnerRecord()->id)
            ->whereHas('bookIndicator', fn ($q) => $q->where('book_id', $bookId))
            ->with('bookIndicator')
            ->get()
            ->pluck('bookIndicator.indicator_id')
            ->toArray();
    }
}
