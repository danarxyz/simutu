<?php

namespace App\Filament\Unit\Pages;

use App\Filament\Concerns\ValidatesReportFilters;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class FiguraMutu extends Page implements HasForms
{
    use InteractsWithForms;
    use ValidatesReportFilters;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Figura Mutu';

    protected static ?string $title = 'Figura Mutu';

    protected static ?string $slug = 'figura-mutu';

    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';

    protected static ?int $navigationSort = 30;

    protected string $view = 'filament.unit.pages.figura-mutu';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
    }

    #[Url(as: 'unit', except: null)]
    public ?int $selectedUnitId = null;

    #[Url(as: 'tahun', except: 0)]
    public int $selectedYear = 0;

    public ?array $data = [];

    public bool $filtersDirty = true;

    public int $refreshKey = 0;

    /**
     * ?unit= dan payload Livewire berasal dari browser: unit yang bukan milik
     * pengguna dibuang supaya nama unit dan ada tidaknya indikatornya tidak
     * terbaca lewat halaman ini.
     */
    private function forgetForeignUnit(): void
    {
        if ($this->selectedUnitId === null) {
            return;
        }

        $owned = Auth::user()->units->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (! in_array((int) $this->selectedUnitId, $owned, true)) {
            $this->selectedUnitId = null;
            unset($this->indicatorRows, $this->selectedUnit);

            Notification::make()
                ->title('Unit tidak tersedia')
                ->body('Unit yang diminta bukan unit Anda, sehingga tidak ditampilkan. Pilih salah satu unit Anda dari daftar.')
                ->warning()->send();
        }
    }

    public function updatedSelectedUnitId(): void
    {
        $this->forgetForeignUnit();
    }

    public function mount(): void
    {
        $this->selectedYear = $this->selectedYear ?: now()->year;

        $this->forgetForeignUnit();

        $units = Auth::user()->units->sortBy('name');
        if (! $this->selectedUnitId && $units->isNotEmpty()) {
            $this->selectedUnitId = $units->first()->id;
        }
        $this->form->fill([
            'unit_id' => $this->selectedUnitId,
            'year' => $this->selectedYear,
        ]);
        $this->filtersDirty = ! $this->selectedUnitId;
    }

    public function updatedData($value, $key): void
    {
        $this->filtersDirty = true;
    }

    public function reportFiltersReady(): bool
    {
        return $this->figuraFiltersComplete();
    }

    public function load(): void
    {
        $ownedIds = auth()->user()->units->pluck('id');
        $filters = $this->validateFiguraFilters($ownedIds->map(fn ($id) => (int) $id)->all());

        $this->selectedUnitId = (int) $filters['unit_id'];
        $this->selectedYear = (int) $filters['year'];
        unset($this->indicatorRows, $this->selectedUnit);
        $this->filtersDirty = false;
    }

    public function form(Schema $schema): Schema
    {
        $unitOptions = Auth::user()->units->sortBy('name')->pluck('name', 'id');
        $yearOptions = collect(Book::availableYears())->map(fn ($y) => (string) $y);

        return $schema->statePath('data')->components([
            Grid::make(5)->schema([
                Select::make('unit_id')
                    ->label('Unit Kerja')
                    ->options($unitOptions)
                    ->visible($unitOptions->count() !== 1)
                    ->helperText($unitOptions->isEmpty()
                        ? 'Akun Anda belum ditugaskan ke unit mana pun. Hubungi admin agar unit Anda ditugaskan.'
                        : null)
                    ->columnSpan(3)
                    ->live(),

                Select::make('year')
                    ->label('Tahun')
                    ->options($yearOptions)
                    ->columnSpan(1)
                    ->live(),

                View::make('filament.admin.components.laporan-submit-button'),
            ]),
        ]);
    }

    #[Computed]
    public function selectedUnit(): ?Unit
    {
        return $this->selectedUnitId ? Unit::find($this->selectedUnitId) : null;
    }

    #[Computed]
    public function indicatorRows(): array
    {
        if (! $this->selectedUnitId) {
            return [];
        }

        $appKey = config('app.name', 'simutu');
        $cacheKey = "{$appKey}:figura_rows:{$this->selectedUnitId}:{$this->selectedYear}";

        return Cache::tags(["figura-rows-{$this->selectedUnitId}"])->remember($cacheKey, now()->addHour(), function () {
            $layerMap = [
                'nasional' => ['label' => 'INM',      'slug' => 'nasional'],
                'prioritas_rs' => ['label' => 'IMP-RS',   'slug' => 'prioritas-rs'],
                'prioritas_unit' => ['label' => 'IMP-Unit', 'slug' => 'prioritas-unit'],
                'unit' => ['label' => 'IM-Unit',  'slug' => 'unit'],
            ];

            return IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->where('unit_id', $this->selectedUnitId)
                ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $this->selectedYear))
                ->with(['bookIndicator.indicator'])
                ->get()
                ->map(function ($mapping) use ($layerMap) {
                    $indicator = $mapping->bookIndicator->indicator;
                    $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
                    ['target' => $target, 'target_type' => $targetType] = BookIndicator::resolveTarget($snapshot, $indicator);
                    $layer = $indicator->layer ?? 'unit';
                    $layerInfo = $layerMap[$layer] ?? ['label' => $layer, 'slug' => 'unit'];

                    return [
                        'judul' => $indicator->judul_indikator,
                        'kategori' => $layerInfo['label'],
                        'layer_slug' => $layerInfo['slug'],
                        'target' => $target,
                        'target_type' => $targetType,
                    ];
                })
                ->sortBy(fn ($r) => array_search($r['layer_slug'], ['nasional', 'prioritas-rs', 'prioritas-unit', 'unit']))
                ->values()
                ->all();
        });
    }

    public function refresh(): void
    {
        $this->refreshKey++;
        unset($this->indicatorRows, $this->selectedUnit);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Refresh')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn () => (bool) $this->selectedUnitId && ! $this->filtersDirty)
                ->action(fn () => $this->refresh()),

            Action::make('downloadPdf')
                ->label('Unduh PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->visible(fn () => (bool) $this->selectedUnitId && ! $this->filtersDirty)
                ->url(fn () => $this->selectedUnitId
                    ? route('figura-mutu.pdf', ['unit' => $this->selectedUnitId, 'year' => $this->selectedYear, 'download' => 1])
                    : null)
                ->openUrlInNewTab(),
        ];
    }
}
