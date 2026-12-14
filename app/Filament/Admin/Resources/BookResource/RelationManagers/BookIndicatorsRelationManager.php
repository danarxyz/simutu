<?php

namespace App\Filament\Admin\Resources\BookResource\RelationManagers;

use App\Enums\SatuanPengukur;
use App\Filament\Admin\Resources\BookResource;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\DetachAction;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\On;

#[Lazy]
class BookIndicatorsRelationManager extends RelationManager
{
    protected static string $relationship = 'indicators';

    protected static ?string $title = 'Indikator dalam Buku';

    public function placeholder(): View
    {
        return view('livewire.placeholders.book-indicators-skeleton');
    }

    #[On('mapping-updated')]
    public function refreshTable(): void
    {
        $this->resetTable();
    }

    private ?array $cachedAlreadyAddedIds = null;

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        $bookId = $this->getOwnerRecord()->id;

        return $table
            ->modifyQueryUsing(fn ($query) => $query->addSelect([
                'unit_mapping_count' => IndicatorUnitMapping::withoutGlobalScopes()
                    ->selectRaw('count(*)')
                    ->join('book_indicators', 'indicator_unit_mappings.book_indicator_id', '=', 'book_indicators.id')
                    ->whereColumn('book_indicators.indicator_id', 'indicators.id')
                    ->where('book_indicators.book_id', $bookId),
            ]))
            ->columns([
                TextColumn::make('judul_indikator')
                    ->label('Nama Indikator')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('layer')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'nasional' => 'Nasional',
                        'prioritas_rs' => 'Prioritas RS',
                        'prioritas_unit' => 'Prioritas Unit',
                        default => 'Unit',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'nasional' => 'danger',
                        'prioritas_rs' => 'warning',
                        'prioritas_unit' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('target_pencapaian')
                    ->label('Target')
                    // pivot membawa snapshot buku ini; kamus bisa berbeda untuk buku lama.
                    ->state(fn (Indicator $record): ?string => ($record->pivot?->setRelation('indicator', $record))?->targetLabel())
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('unit_mapping_count')
                    ->label('Unit')
                    ->state(fn (Indicator $record): string => ($record->unit_mapping_count ?? 0).' unit')
                    ->badge()
                    ->color(fn (string $state): string => (int) $state > 0 ? 'success' : 'gray'),
            ])
            ->defaultSort('judul_indikator')
            ->filters([
                SelectFilter::make('layer')
                    ->label('Kategori')
                    ->options([
                        'nasional' => 'Nasional',
                        'prioritas_rs' => 'Prioritas RS',
                        'prioritas_unit' => 'Prioritas Unit',
                        'unit' => 'Unit',
                    ]),
            ])
            ->emptyStateHeading('Belum ada indikator di buku ini')
            ->emptyStateDescription('Klik "Tambah Indikator" untuk memilih indikator aktif dari kamus.')
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
            ->headerActions([
                // Aksi khusus memeriksa sendiri dengan aturan edit buku yang sama
                // (manajemen hanya melihat); halaman induk hanya memeriksa saat dibuka.
                Action::make('tambahIndikator')
                    ->authorize(fn (): bool => BookResource::canEdit($this->getOwnerRecord()))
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
                                Action::make('clearSearch')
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
                        $book = $this->getOwnerRecord();

                        foreach ($data['indicator_ids'] as $id) {
                            $indicator = Indicator::findOrFail($id);

                            BookIndicator::firstOrCreate(
                                ['book_id' => $book->id, 'indicator_id' => $id],
                                ['snapshot_data' => $indicator->toArray()],
                            );
                        }

                        Notification::make()
                            ->title(count($data['indicator_ids']).' indikator ditambahkan ke buku')
                            ->duration(3000)->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('kelolaUnit')
                    ->authorize(fn (): bool => BookResource::canEdit($this->getOwnerRecord()))
                    ->label('Kelola Unit')
                    ->icon('heroicon-o-building-office-2')
                    ->color('info')
                    ->modalHeading(fn (Indicator $record) => 'Kelola Unit — '.$record->judul_indikator)
                    ->modalWidth(Width::Large)
                    ->fillForm(function (Indicator $record): array {
                        $bookIndicator = $this->getOwnerRecord()
                            ->bookIndicators()
                            ->where('indicator_id', $record->id)
                            ->first();

                        $mappedUnitIds = $bookIndicator
                            ? $bookIndicator->mappings()->pluck('unit_id')->map(fn ($id) => (string) $id)->toArray()
                            : [];

                        return ['unit_ids' => $mappedUnitIds];
                    })
                    ->form([
                        CheckboxList::make('unit_ids')
                            ->label('Unit yang dipetakan')
                            // Unit nonaktif tetap ditawarkan: pemetaan adalah syarat
                            // mengaktifkannya (ADR-022). Tanpa ini unit baru tidak ada di
                            // daftar sama sekali, sehingga tidak pernah bisa dipetakan dari
                            // sini padahal EditUnit menolak aktivasi sampai ia dipetakan.
                            ->options(
                                Unit::orderByDesc('is_active')
                                    ->orderBy('name')
                                    ->get(['id', 'name', 'is_active'])
                                    ->mapWithKeys(fn (Unit $unit): array => [
                                        $unit->id => $unit->is_active ? $unit->name : "{$unit->name} (nonaktif)",
                                    ])
                                    ->toArray()
                            )
                            ->bulkToggleable()
                            ->columns(2),
                    ])
                    ->action(function (Indicator $record, array $data): void {
                        $bookIndicator = $this->getOwnerRecord()
                            ->bookIndicators()
                            ->where('indicator_id', $record->id)
                            ->first();

                        if (! $bookIndicator) {
                            return;
                        }

                        $newUnitIds = array_map('intval', $data['unit_ids'] ?? []);
                        $currentMappings = $bookIndicator->mappings()->with('dailyInputs')->get();

                        // Remove unchecked units (only if no daily inputs)
                        $blocked = 0;
                        foreach ($currentMappings as $mapping) {
                            if (! in_array($mapping->unit_id, $newUnitIds)) {
                                if ($mapping->dailyInputs->isNotEmpty()) {
                                    $blocked++;
                                } else {
                                    $mapping->delete();
                                }
                            }
                        }

                        // Add newly checked units
                        $existingUnitIds = $bookIndicator->mappings()->pluck('unit_id')->toArray();
                        foreach ($newUnitIds as $unitId) {
                            if (! in_array($unitId, $existingUnitIds)) {
                                IndicatorUnitMapping::create([
                                    'book_indicator_id' => $bookIndicator->id,
                                    'unit_id' => $unitId,
                                ]);
                            }
                        }

                        if ($blocked > 0) {
                            Notification::make()
                                ->title("{$blocked} unit tidak bisa dilepas dari buku ini")
                                ->body('Unit-unit tersebut sudah memiliki data input. Hapus data harian terlebih dahulu.')
                                ->duration(5000)->warning()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Pemetaan unit diperbarui')
                                ->duration(3000)->success()
                                ->send();
                        }
                    }),
                DetachAction::make()
                    ->authorize(fn (): bool => BookResource::canEdit($this->getOwnerRecord()))
                    ->label('Hapus dari Buku')
                    ->before(function ($record) {
                        $bookIndicator = $this->getOwnerRecord()
                            ->bookIndicators()
                            ->where('indicator_id', $record->id)
                            ->first();

                        if ($bookIndicator && $bookIndicator->mappings()->whereHas('dailyInputs')->exists()) {
                            Notification::make()
                                ->title('Indikator tidak dapat dihapus dari buku')
                                ->body('Sudah ada data input untuk indikator ini. Hapus data harian terlebih dahulu.')
                                ->persistent()->danger()->send();
                            $this->halt();
                        }
                    })
                    ->action(function (Indicator $record) {
                        $bookIndicator = $this->getOwnerRecord()
                            ->bookIndicators()
                            ->where('indicator_id', $record->id)
                            ->first();

                        if ($bookIndicator) {
                            $bookIndicator->delete();
                        }

                        Notification::make()
                            ->title('Indikator berhasil dihapus dari buku')
                            ->duration(3000)->success()
                            ->send();
                    }),
            ]);
    }

    private function getAlreadyAddedIndicatorIds(): array
    {
        return $this->cachedAlreadyAddedIds ??= $this->getOwnerRecord()
            ->bookIndicators()
            ->pluck('indicator_id')
            ->toArray();
    }

    private function getAvailableIndicators(?string $layerFilter, ?string $search = null): Collection
    {
        return Indicator::where('is_active', true)
            ->whereNotIn('id', $this->getAlreadyAddedIndicatorIds())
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
                $target = $ind->targetLabel() ?? '-';
                $satuan = SatuanPengukur::tryFrom((string) $ind->satuan_pengukur)?->getLabel();

                return [$ind->id => $target.($satuan !== null ? " · {$satuan}" : '')];
            })
            ->toArray();
    }
}
