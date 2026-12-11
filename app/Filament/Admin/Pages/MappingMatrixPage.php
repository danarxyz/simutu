<?php

namespace App\Filament\Admin\Pages;

use App\Enums\BookStatus;
use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MappingMatrixPage extends Page implements HasForms, HasTable
{
    use InteractsWithForms, InteractsWithTable;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'Pemetaan Indikator';

    protected static \UnitEnum|string|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 5;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Pemetaan Indikator ke Unit';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected string $view = 'filament.admin.pages.mapping-matrix-page';

    /** Diperiksa di setiap request, termasuk dari tab lama setelah role diturunkan. */
    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public ?array $data = [];

    public ?int $selectedBookId = null;

    public function mount(): void
    {
        $book = Book::where('status', BookStatus::Active)->first()
            ?? Book::orderByDesc('year')->first();

        $this->selectedBookId = $book?->id;

        $this->form->fill([
            'unit_id' => Unit::where('is_active', true)->orderBy('name')->value('id'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->schema([
                        Select::make('unit_id')
                            ->label('Unit')
                            ->options(function () {
                                // Unit nonaktif ikut ditawarkan: unit baru baru bisa
                                // diaktifkan setelah punya pemetaan (ADR-022).
                                return Unit::query()
                                    ->withCount(['mappings as indicator_count' => fn ($q) => $q
                                        ->when($this->selectedBookId, fn ($q) => $q->whereHas('bookIndicator', fn ($q2) => $q2->where('book_id', $this->selectedBookId)
                                        )
                                        ),
                                    ])
                                    ->orderByDesc('is_active')
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (Unit $unit) => [
                                        $unit->id => ($unit->indicator_count > 0
                                            ? "{$unit->name} — {$unit->indicator_count} indikator"
                                            : "{$unit->name} — belum dipetakan")
                                            .($unit->is_active ? '' : ' (nonaktif)'),
                                    ]);
                            })
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn () => $this->resetTable()),
                    ])
                    ->columns(2),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getIndicatorQuery())
            ->columns([
                TextColumn::make('bookIndicator.indicator.judul_indikator')
                    ->label('Judul Indikator')
                    ->searchable()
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
                    ->formatStateUsing(function ($state, $record) {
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
            ->recordActions([
                DeleteAction::make()
                    ->authorize(fn (): bool => static::canAccess())
                    ->label('Hapus dari Unit')
                    ->before(function (IndicatorUnitMapping $record, DeleteAction $action) {
                        if ($record->dailyInputs()->exists()) {
                            Notification::make()
                                ->title('Tidak dapat dihapus dari pemetaan')
                                ->body('Unit ini sudah mengisi data harian untuk indikator ini. Hapus data harian terlebih dahulu jika ingin memisahkan.')
                                ->persistent()->danger()->send();
                            $action->cancel();
                        }
                    })
                    ->after(fn () => $this->dispatch('$refresh')),
            ])
            ->headerActions([
                Action::make('addIndicator')
                    ->authorize(fn (): bool => static::canAccess())
                    ->label('Tambah Indikator')
                    ->icon('heroicon-o-plus')
                    ->visible(fn () => filled($this->data['unit_id'] ?? null) && filled($this->selectedBookId))
                    ->slideOver()
                    ->modalWidth(Width::Large)
                    ->form([
                        CheckboxList::make('indicator_ids')
                            ->label('Pilih Indikator')
                            ->options(fn () => $this->getAvailableIndicatorOptions())
                            ->descriptions(fn () => $this->getAvailableIndicatorDescriptions())
                            ->searchable()
                            ->bulkToggleable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $unitId = $this->data['unit_id'] ?? null;
                        if (! $unitId || ! $this->selectedBookId) {
                            return;
                        }

                        foreach ($data['indicator_ids'] as $indicatorId) {
                            $indicator = Indicator::findOrFail($indicatorId);

                            // Auto-create BookIndicator with snapshot if not exists
                            $bookIndicator = BookIndicator::firstOrCreate(
                                ['book_id' => $this->selectedBookId, 'indicator_id' => $indicatorId],
                                // Di-cast 'array' oleh model; jangan json_encode sendiri.
                                ['snapshot_data' => $indicator->toArray()],
                            );

                            IndicatorUnitMapping::firstOrCreate([
                                'book_indicator_id' => $bookIndicator->id,
                                'unit_id' => $unitId,
                            ]);
                        }

                        Notification::make()
                            ->title(count($data['indicator_ids']).' indikator berhasil dipetakan')
                            ->duration(3000)->success()->send();

                        $this->resetTable();
                        $this->dispatch('$refresh');
                    }),
            ])
            ->emptyStateHeading(
                filled($this->data['unit_id'] ?? null)
                    ? 'Belum ada indikator untuk unit ini'
                    : 'Pilih unit terlebih dahulu'
            )
            ->emptyStateDescription(
                filled($this->data['unit_id'] ?? null)
                    ? 'Klik "Tambah Indikator" untuk memetakan indikator dari buku aktif.'
                    : null
            );
    }

    private function getIndicatorQuery(): Builder
    {
        $unitId = $this->data['unit_id'] ?? null;

        if (! $unitId || ! $this->selectedBookId) {
            return IndicatorUnitMapping::whereNull('id');
        }

        return IndicatorUnitMapping::withoutGlobalScopes()
            ->with(['bookIndicator.indicator'])
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator', fn ($q) => $q->where('book_id', $this->selectedBookId));
    }

    private function getAvailableIndicatorOptions(): array
    {
        $unitId = $this->data['unit_id'] ?? null;

        if (! $unitId || ! $this->selectedBookId) {
            return [];
        }

        // Indicator IDs already mapped to this unit in this book
        $mappedIndicatorIds = IndicatorUnitMapping::withoutGlobalScopes()
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator', fn ($q) => $q->where('book_id', $this->selectedBookId))
            ->with('bookIndicator')
            ->get()
            ->pluck('bookIndicator.indicator_id')
            ->toArray();

        return Indicator::where('is_active', true)
            ->whereNotIn('id', $mappedIndicatorIds)
            ->orderBy('judul_indikator')
            ->get()
            ->mapWithKeys(function (Indicator $ind) {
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

    private function getAvailableIndicatorDescriptions(): array
    {
        $unitId = $this->data['unit_id'] ?? null;

        if (! $unitId || ! $this->selectedBookId) {
            return [];
        }

        $mappedIndicatorIds = IndicatorUnitMapping::withoutGlobalScopes()
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator', fn ($q) => $q->where('book_id', $this->selectedBookId))
            ->with('bookIndicator')
            ->get()
            ->pluck('bookIndicator.indicator_id')
            ->toArray();

        return Indicator::where('is_active', true)
            ->whereNotIn('id', $mappedIndicatorIds)
            ->orderBy('judul_indikator')
            ->get()
            ->mapWithKeys(function (Indicator $ind) {
                $target = $ind->target_pencapaian !== null
                    ? SatuanPengukur::Persentase->targetLabel((float) $ind->target_pencapaian, TargetType::tryFrom((string) $ind->target_type) ?? TargetType::Maximize)
                    : 'Target: —';
                $satuan = $ind->satuan_pengukur ? " · {$ind->satuan_pengukur}" : '';

                return [$ind->id => "{$target}{$satuan}"];
            })
            ->toArray();
    }

    protected function getHeaderActions(): array
    {
        $book = $this->selectedBookId ? Book::find($this->selectedBookId) : null;

        return [
            Action::make('bookInfo')
                ->label($book ? "Buku: {$book->title}" : 'Tidak ada buku aktif')
                ->icon('heroicon-o-book-open')
                ->color($book ? match ($book->status) {
                    BookStatus::Active => 'success',
                    BookStatus::Draft => 'gray',
                    default => 'warning',
                } : 'danger')
                ->disabled(),
        ];
    }
}
