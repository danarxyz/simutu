<?php

namespace App\Filament\Admin\Pages;

use App\Enums\SettingKey;
use App\Filament\Admin\Resources\UnitResource;
use App\Filament\Concerns\ValidatesReportFilters;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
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

    public static function canManageAppearance(): bool
    {
        return auth()->user()?->fresh()?->hasRole('admin') ?? false;
    }

    public function mount(): void
    {
        $this->selectedYear = $this->selectedYear ?: now()->year;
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
        $filters = $this->validateFiguraFilters();

        $this->selectedUnitId = (int) $filters['unit_id'];
        $this->selectedYear = (int) $filters['year'];
        unset($this->indicatorRows, $this->selectedUnit);
        $this->filtersDirty = false;
    }

    public function form(Schema $schema): Schema
    {
        $yearOptions = collect(Book::availableYears())->map(fn ($y) => (string) $y);

        return $schema->statePath('data')->components([
            Grid::make(5)->schema([
                Select::make('unit_id')
                    ->label('Unit Kerja')
                    ->placeholder('Pilih unit...')
                    ->searchable()
                    ->options(Unit::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->helperText(fn () => Unit::where('is_active', true)->exists()
                        ? null
                        : new HtmlString(
                            'Tidak ada unit aktif. Unit baru dibuat nonaktif sampai punya PIC dan indikator yang dipetakan di buku aktif. '
                            .'<a href="'.UnitResource::getUrl('index').'" class="font-medium underline">Buka Daftar Unit</a> untuk melengkapinya.'
                        ))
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
        unset($this->indicatorRows, $this->selectedUnit, $this->backgroundPreview);
    }

    #[Computed]
    public function backgroundPreview(): ?string
    {
        return self::backgroundDataUri();
    }

    public static function backgroundDataUri(): ?string
    {
        $path = Setting::get(SettingKey::FiguraMutuBg);
        if (! $path) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        return 'data:'.($disk->mimeType($path) ?: 'image/png').';base64,'.base64_encode($disk->get($path));
    }

    protected function getHeaderActions(): array
    {
        $hasBg = Setting::get(SettingKey::FiguraMutuBg) !== null;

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

            // Pengaturan tampilan PDF berlaku untuk seluruh RS: hanya admin
            // (superadmin juga memegang role ini). Manajemen hanya melihat dan
            // mengunduh. Diperiksa tiap request, bukan hanya saat halaman dibuka.
            Action::make('uploadBg')
                ->authorize(fn (): bool => static::canManageAppearance())
                ->label($hasBg ? 'Ganti Background' : 'Unggah Background')
                ->icon('heroicon-o-photo')
                ->color('gray')
                ->modalHeading($hasBg ? 'Ganti Background Figura Mutu' : 'Unggah Background Figura Mutu')
                ->modalSubmitActionLabel($hasBg ? 'Ya, Ganti Background' : 'Ya, Unggah')
                ->modalCancelActionLabel('Tidak, Batal')
                ->form(function () use ($hasBg): array {
                    $fields = [];

                    if ($hasBg) {
                        $fields[] = View::make('filament.schemas.figura-bg-image')
                            ->viewData(['url' => self::backgroundDataUri()]);
                    }

                    $fields[] = FileUpload::make('bg_image')
                        ->label($hasBg ? 'Ganti dengan Gambar Baru' : 'Gambar Background PDF')
                        ->helperText('PNG/JPG/WEBP portrait, maks 3 MB. Gambar menjadi frame halaman penuh di belakang konten.')
                        ->image()
                        ->disk('local')
                        ->visibility('private')
                        ->directory('figura-mutu')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(3072)
                        ->required();

                    return $fields;
                })
                ->action(function (array $data) use ($hasBg) {
                    if ($hasBg) {
                        $old = Setting::get(SettingKey::FiguraMutuBg);
                        if ($old) {
                            Storage::disk('local')->delete($old);
                        }
                    }

                    Setting::updateOrCreate(
                        ['key' => SettingKey::FiguraMutuBg->value],
                        [
                            'value' => $data['bg_image'],
                            'description' => 'Background image untuk Figura Mutu PDF',
                            'updated_by' => auth()->id(),
                        ]
                    );

                    Notification::make()->title('Background Figura Mutu disimpan')->duration(3000)->success()->send();
                    $this->refresh();
                }),

            Action::make('aturLayout')
                ->authorize(fn (): bool => static::canManageAppearance())
                ->label('Atur Posisi Konten')
                ->icon('heroicon-o-arrows-pointing-out')
                ->color('gray')
                ->modalHeading('Atur Area Isi Figura Mutu')
                ->modalDescription('Gunakan satuan mm untuk menempatkan konten portrait di kotak kosong pada frame.')
                ->modalSubmitActionLabel('Simpan Pengaturan')
                ->fillForm(fn (): array => [
                    'content_x' => Setting::get(SettingKey::FiguraMutuContentX),
                    'content_y' => Setting::get(SettingKey::FiguraMutuContentY),
                    'content_width' => Setting::get(SettingKey::FiguraMutuContentWidth),
                    'content_height' => Setting::get(SettingKey::FiguraMutuContentHeight),
                    'content_scale' => Setting::get(SettingKey::FiguraMutuContentScale),
                ])
                ->form([
                    Grid::make(2)->schema([
                        TextInput::make('content_x')
                            ->label('Posisi X')
                            ->suffix('mm')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(210)
                            ->required(),

                        TextInput::make('content_y')
                            ->label('Posisi Y')
                            ->suffix('mm')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(297)
                            ->required(),

                        TextInput::make('content_width')
                            ->label('Lebar Area Isi')
                            ->suffix('mm')
                            ->numeric()
                            ->minValue(40)
                            ->maxValue(210)
                            ->required(),

                        TextInput::make('content_height')
                            ->label('Tinggi Area Isi')
                            ->suffix('mm')
                            ->numeric()
                            ->minValue(40)
                            ->maxValue(297)
                            ->required(),

                        TextInput::make('content_scale')
                            ->label('Skala Konten')
                            ->suffix('%')
                            ->numeric()
                            ->minValue(50)
                            ->maxValue(150)
                            ->required()
                            ->columnSpan(2),
                    ]),
                ])
                ->action(function (array $data) {
                    $settings = [
                        SettingKey::FiguraMutuContentX->value => [
                            'value' => (string) (int) $data['content_x'],
                            'description' => 'Posisi horizontal area isi Figura Mutu dari kiri halaman dalam mm',
                        ],
                        SettingKey::FiguraMutuContentY->value => [
                            'value' => (string) (int) $data['content_y'],
                            'description' => 'Posisi vertikal area isi Figura Mutu dari atas halaman dalam mm',
                        ],
                        SettingKey::FiguraMutuContentWidth->value => [
                            'value' => (string) (int) $data['content_width'],
                            'description' => 'Lebar area isi Figura Mutu dalam mm',
                        ],
                        SettingKey::FiguraMutuContentHeight->value => [
                            'value' => (string) (int) $data['content_height'],
                            'description' => 'Tinggi area isi Figura Mutu dalam mm',
                        ],
                        SettingKey::FiguraMutuContentScale->value => [
                            'value' => (string) (int) $data['content_scale'],
                            'description' => 'Skala konten Figura Mutu dalam persen',
                        ],
                    ];

                    foreach ($settings as $key => $payload) {
                        Setting::updateOrCreate(
                            ['key' => $key],
                            $payload + ['updated_by' => auth()->id()],
                        );
                    }

                    Notification::make()->title('Posisi konten Figura Mutu disimpan')->duration(3000)->success()->send();
                    $this->refresh();
                }),

            Action::make('removeBg')
                ->authorize(fn (): bool => static::canManageAppearance())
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
                        Storage::disk('local')->delete($setting->value);
                        $setting->delete();
                    }
                    Notification::make()->title('Background Figura Mutu dihapus')->duration(3000)->success()->send();
                    $this->refresh();
                }),
        ];
    }
}
