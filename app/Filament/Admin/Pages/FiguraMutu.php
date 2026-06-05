<?php

namespace App\Filament\Admin\Pages;

use App\Models\Book;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class FiguraMutu extends Page implements HasForms
{
    use InteractsWithForms;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Figura Mutu';
    protected static ?string $title = 'Figura Mutu';
    protected static ?string $slug = 'figura-mutu';
    protected static \UnitEnum|string|null $navigationGroup = 'Laporan';
    protected static ?int $navigationSort = 5;
    protected string $view = 'filament.admin.pages.figura-mutu';

    #[Url(as: 'unit', except: null)]
    public ?int $selectedUnitId = null;

    #[Url(as: 'tahun', except: 0)]
    public int $selectedYear = 0;

    public ?array $data = [];
    public bool $filtersDirty = true;
    public int $refreshKey = 0;

    public function mount(): void
    {
        $this->selectedYear = $this->selectedYear ?: now()->year;
        $this->form->fill([
            'unit_id' => $this->selectedUnitId,
            'year'    => $this->selectedYear,
        ]);
        $this->filtersDirty = ! $this->selectedUnitId;
    }

    public function updatedData($value, $key): void
    {
        $this->filtersDirty = true;
    }

    public function load(): void
    {
        $this->selectedUnitId = $this->data['unit_id'] ? (int) $this->data['unit_id'] : null;
        $this->selectedYear   = (int) ($this->data['year'] ?? now()->year);
        unset($this->indicatorRows, $this->selectedUnit);
        $this->filtersDirty = false;
    }

    public function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        $yearOptions = collect(Book::availableYears())->map(fn ($y) => (string) $y);

        return $schema->statePath('data')->components([
            Grid::make(5)->schema([
                Select::make('unit_id')
                    ->label('Unit Kerja')
                    ->placeholder('Pilih unit...')
                    ->searchable()
                    ->options(Unit::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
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
        if (! $this->selectedUnitId) return [];

        $appKey = config('app.name', 'simutu');
        $cacheKey = "{$appKey}:figura_rows:{$this->selectedUnitId}:{$this->selectedYear}";

        return Cache::tags(["figura-rows-{$this->selectedUnitId}"])->remember($cacheKey, now()->addHour(), function () {
            $layerMap = [
                'nasional'       => ['label' => 'INM',      'slug' => 'nasional'],
                'prioritas_rs'   => ['label' => 'IMP-RS',   'slug' => 'prioritas-rs'],
                'prioritas_unit' => ['label' => 'IMP-Unit', 'slug' => 'prioritas-unit'],
                'unit'           => ['label' => 'IM-Unit',  'slug' => 'unit'],
            ];

            return IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->where('unit_id', $this->selectedUnitId)
                ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $this->selectedYear))
                ->with(['bookIndicator.indicator'])
                ->get()
                ->map(function ($mapping) use ($layerMap) {
                    $indicator  = $mapping->bookIndicator->indicator;
                    $snapshot   = $mapping->bookIndicator->snapshot_data ?? [];
                    $target     = isset($snapshot['target_pencapaian'])
                        ? (float) $snapshot['target_pencapaian']
                        : ($indicator->target_pencapaian !== null ? (float) $indicator->target_pencapaian : null);
                    $targetType = $snapshot['target_type'] ?? $indicator->target_type ?? 'maximize';
                    $layer      = $indicator->layer ?? 'unit';
                    $layerInfo  = $layerMap[$layer] ?? ['label' => $layer, 'slug' => 'unit'];

                    return [
                        'judul'       => $indicator->judul_indikator,
                        'kategori'    => $layerInfo['label'],
                        'layer_slug'  => $layerInfo['slug'],
                        'target'      => $target,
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
        $hasBg = Setting::get(SettingKey::FiguraMutuBg) !== null;

        return [
            Action::make('refresh')
                ->label('Refresh')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn () => (bool) $this->selectedUnitId)
                ->action(fn () => $this->refresh()),

            Action::make('downloadPdf')
                ->label('Unduh PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->visible(fn () => (bool) $this->selectedUnitId)
                ->url(fn () => $this->selectedUnitId
                    ? route('figura-mutu.pdf', ['unit' => $this->selectedUnitId, 'year' => $this->selectedYear, 'download' => 1])
                    : null)
                ->openUrlInNewTab(),

            Action::make('uploadBg')
                ->label($hasBg ? 'Ganti Background' : 'Unggah Background')
                ->icon('heroicon-o-photo')
                ->color('gray')
                ->modalHeading($hasBg ? 'Ganti Background Figura Mutu' : 'Unggah Background Figura Mutu')
                ->modalSubmitActionLabel($hasBg ? 'Ya, Ganti Background' : 'Ya, Unggah')
                ->modalCancelActionLabel('Tidak, Batal')
                ->form(function () use ($hasBg): array {
                    $fields = [];

                    if ($hasBg) {
                        $bgPath = Setting::get(SettingKey::FiguraMutuBg);
                        $url    = Storage::disk('public')->url($bgPath);
                        $fields[] = View::make('filament.schemas.figura-bg-image')
                            ->viewData(['url' => $url]);
                    }

                    $fields[] = FileUpload::make('bg_image')
                        ->label($hasBg ? 'Ganti dengan Gambar Baru' : 'Gambar Background PDF')
                        ->helperText('PNG/JPG/WEBP, maks 3 MB. Ditampilkan transparan di belakang teks.')
                        ->image()
                        ->disk('public')
                        ->directory('figura-mutu')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(3072)
                        ->required();

                    return $fields;
                })
                ->action(function (array $data) use ($hasBg) {
                    if ($hasBg) {
                        $old = Setting::get(SettingKey::FiguraMutuBg);
                        if ($old) Storage::disk('public')->delete($old);
                    }

                    Setting::updateOrCreate(
                        ['key' => SettingKey::FiguraMutuBg->value],
                        [
                            'value'       => $data['bg_image'],
                            'description' => 'Background image untuk Figura Mutu PDF',
                            'updated_by'  => auth()->id(),
                        ]
                    );

                    Notification::make()->title('Background Figura Mutu disimpan')->duration(3000)->success()->send();
                    $this->refresh();
                }),

            Action::make('removeBg')
                ->label('Hapus Background')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible($hasBg)
                ->requiresConfirmation()
                ->modalHeading('Hapus Background Figura Mutu?')
                ->modalDescription('Background akan dihapus dari semua PDF figura mutu. Tindakan ini tidak dapat dibatalkan.')
                ->modalSubmitActionLabel('Ya, Hapus Background')
                ->modalCancelActionLabel('Tidak, Batal')
                ->action(function () {
                    $setting = Setting::where('key', SettingKey::FiguraMutuBg->value)->first();
                    if ($setting) {
                        Storage::disk('public')->delete($setting->value);
                        $setting->delete();
                    }
                    Notification::make()->title('Background Figura Mutu dihapus')->duration(3000)->success()->send();
                    $this->refresh();
                }),
        ];
    }
}
