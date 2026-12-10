<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\InLaporanMenu;
use App\Filament\Concerns\HasIndicatorTrend;
use App\Filament\Concerns\ValidatesReportFilters;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Book;
use App\Models\Export;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use App\Services\ExportCreationService;
use App\Services\LaporanService;
use App\Services\LatestValidatedReportPeriod;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class LaporanUnit extends Page implements HasForms
{
    use HasIndicatorTrend;
    use InLaporanMenu;
    use InteractsWithForms;
    use ValidatesReportFilters;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected string $view = 'filament.admin.pages.laporan-unit';

    protected static ?string $navigationLabel = 'Laporan Unit';

    protected static ?string $title = 'Laporan Unit';

    protected static ?string $slug = 'laporan-unit';

    protected static \UnitEnum|string|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 4;

    #[Url(as: 'unit', except: '')]
    public string $unitParam = '';

    #[Url(as: 'bulan', except: '')]
    public string $bulanParam = '';

    #[Url]
    public ?array $data = [];

    public array $columns = [];

    public array $tableData = [];

    /** Filter tervalidasi dari tombol Tampilkan; satu-satunya sumber untuk ekspor. */
    #[Locked]
    public array $appliedFilters = [];

    public bool $filtersDirty = true;

    public array $defaultReportPeriod = [];

    #[Computed]
    public function unitOverview(): array
    {
        $year = (int) ($this->data['tahun'] ?? now()->year);
        $counts = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($query) => $query->where('year', $year))
            ->selectRaw('unit_id, COUNT(*) AS indicator_count')
            ->groupBy('unit_id')
            ->pluck('indicator_count', 'unit_id');

        return Unit::query()
            ->where('is_active', true)
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'indicator_count' => (int) $counts->get($unit->id, 0),
            ])
            ->values()
            ->all();
    }

    public function mount(): void
    {
        $defaultPeriod = app(LatestValidatedReportPeriod::class)->resolve();
        $this->defaultReportPeriod = $defaultPeriod;
        $unitId = $this->unitParam ? (int) $this->unitParam : ($this->data['unit_id'] ?? null);
        $tahun = null;
        $bulan = null;

        if ($this->bulanParam && preg_match('/^(\d{4})-(\d{2})$/', $this->bulanParam, $m)) {
            $tahun = (int) $m[1];
            $bulan = (int) $m[2];
        } else {
            $tahun = isset($this->data['tahun']) ? (int) $this->data['tahun'] : null;
            $bulan = isset($this->data['dinamis']) ? (int) $this->data['dinamis'] : null;
        }

        $this->form->fill(array_merge([
            'unit_id' => $unitId,
            'tampilan_periode' => $bulan ? ($this->data['tampilan_periode'] ?? 'bulanan') : 'bulanan',
            'dinamis' => $bulan ?? $defaultPeriod['month'],
            'tahun' => $tahun ?? $defaultPeriod['year'],
        ], $this->data ?? []));

        $this->updateColumns();

        if (! empty($this->data['tampilan_periode'])) {
            $this->submit(app(LaporanService::class));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('export_pdf')
                    ->label('Ekspor PDF')
                    ->icon('heroicon-m-document-arrow-down')
                    ->color('danger')
                    ->disabled(fn () => empty($this->tableData))
                    ->action(function () {
                        if ($this->guardExport()) {
                            return;
                        }

                        $pdfExport = app(ExportCreationService::class)->create(
                            auth()->id(),
                            'laporan_unit_pdf',
                            $this->appliedFilters,
                        );

                        if (! $pdfExport) {
                            $this->notifyExportAlreadyProcessing();

                            return;
                        }

                        ExportLaporanPdfJob::dispatch(
                            auth()->id(),
                            $pdfExport->id,
                            'unit',
                            $this->appliedFilters,
                        );

                        Notification::make()
                            ->title('Ekspor Sedang Diproses')
                            ->body('Ekspor sedang diproses, silakan cek Riwayat Ekspor.')
                            ->success()
                            ->send();

                        session()->flash('export_started', $pdfExport->id);
                        $this->redirect(url('/admin/export-history'));
                    }),
                Action::make('export_excel')
                    ->label('Ekspor Excel')
                    ->icon('heroicon-m-table-cells')
                    ->color('success')
                    ->disabled(fn () => empty($this->tableData))
                    ->action(function () {
                        if ($this->guardExport()) {
                            return;
                        }

                        $xlsExport = app(ExportCreationService::class)->create(
                            auth()->id(),
                            'laporan_unit_excel',
                            $this->appliedFilters,
                        );

                        if (! $xlsExport) {
                            $this->notifyExportAlreadyProcessing();

                            return;
                        }

                        ExportLaporanExcelJob::dispatch(
                            auth()->id(),
                            $xlsExport->id,
                            'unit',
                            $this->appliedFilters,
                        );

                        Notification::make()
                            ->title('Ekspor Sedang Diproses')
                            ->body('Ekspor sedang diproses, silakan cek Riwayat Ekspor.')
                            ->success()
                            ->send();

                        session()->flash('export_started', $xlsExport->id);
                        $this->redirect(url('/admin/export-history'));
                    }),
            ])
                ->label('Ekspor Laporan')
                ->icon('heroicon-m-chevron-down')
                ->color(fn () => empty($this->tableData) ? 'gray' : 'primary')
                ->button()
                ->extraAttributes(fn () => empty($this->tableData) ? [
                    'disabled' => 'disabled',
                    'style' => 'pointer-events: none; cursor: not-allowed;',
                ] : []),
        ];
    }

    public function form($form)
    {
        return $form
            ->statePath('data')
            ->schema([
                Grid::make(5)
                    ->schema([
                        Select::make('unit_id')
                            ->label('1. Unit Kerja')
                            ->placeholder('Semua unit')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => Unit::query()
                                ->where('name', 'ilike', "%{$search}%")
                                ->orWhere('code', 'ilike', "%{$search}%")
                                ->limit(50)
                                ->pluck('name', 'id')
                                ->toArray()
                            )
                            ->options(Unit::query()->limit(50)->pluck('name', 'id'))
                            ->getOptionLabelUsing(fn ($value): ?string => Unit::find($value)?->name)
                            ->live(),

                        Select::make('tampilan_periode')
                            ->label('2. Tampilan Periode')
                            ->options([
                                'bulanan' => 'Bulanan',
                                'triwulan' => 'Triwulan',
                                'semester' => 'Semester',
                                'tahunan' => 'Tahunan',
                            ])
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('dinamis', null)),

                        Select::make('dinamis')
                            ->label(fn (Get $get) => '3. '.match ($get('tampilan_periode')) {
                                'bulanan' => 'Pilih Bulan',
                                'triwulan' => 'Pilih Triwulan',
                                'semester' => 'Pilih Semester',
                                default => 'Pilih Periode'
                            })
                            ->placeholder(fn (Get $get) => blank($get('tampilan_periode')) ? 'Pilih periode dulu' : '-')
                            ->options(fn (Get $get) => match ($get('tampilan_periode')) {
                                'bulanan' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F')])->all(),
                                'triwulan' => [1 => 'TW 1', 2 => 'TW 2', 3 => 'TW 3', 4 => 'TW 4'],
                                'semester' => [1 => 'Semester 1', 2 => 'Semester 2'],
                                default => []
                            })
                            ->required(fn (Get $get) => $get('tampilan_periode') !== 'tahunan')
                            ->visible(fn (Get $get) => $get('tampilan_periode') !== 'tahunan')
                            ->disabled(fn (Get $get) => blank($get('tampilan_periode')))
                            ->live(),

                        Select::make('tahun')
                            ->label('4. Pilih Tahun')
                            ->options(function () {
                                $years = Book::availableYears();
                                if (empty($years)) {
                                    $years = [date('Y') => date('Y')];
                                }

                                return $years;
                            })
                            ->placeholder(fn (Get $get) => blank($get('tampilan_periode')) ? 'Pilih periode dulu' : null)
                            ->default(date('Y'))
                            ->required()
                            ->disabled(fn (Get $get) => blank($get('tampilan_periode')))
                            ->live(),

                        // Baris ke-4: Tombol Tampilkan
                        View::make('filament.admin.components.laporan-submit-button'),
                    ]),
            ]);
    }

    public function updatedData($value, $key)
    {
        $this->filtersDirty = true;
        $this->updateColumns();
    }

    public function reportFiltersReady(): bool
    {
        return $this->reportFiltersComplete(requiresUnit: filled($this->data['unit_id'] ?? null));
    }

    protected function updateColumns(): void
    {
        $periodeType = $this->data['tampilan_periode'] ?? null;
        $val = (int) ($this->data['dinamis'] ?? 1);
        $allMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

        $this->columns = match ($periodeType) {
            'bulanan' => $val >= 1 && $val <= 12 ? [$allMonths[$val - 1]] : [],
            'triwulan' => $val >= 1 && $val <= 4 ? array_slice($allMonths, ($val - 1) * 3, 3) : [],
            'semester' => $val >= 1 && $val <= 2 ? array_slice($allMonths, ($val - 1) * 6, 6) : [],
            'tahunan' => $allMonths,
            default => [], // null / belum dipilih → kosong
        };
    }

    private function guardExport(): bool
    {
        try {
            $this->validateReportFilters(requiresUnit: true);
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Filter Belum Lengkap')
                ->body('Pilih unit dan periode, lalu tampilkan laporan terlebih dahulu.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        if ($this->filtersDirty || empty($this->tableData) || $this->appliedFilters === []) {
            Notification::make()
                ->title('Tampilkan laporan dulu')
                ->body('Filter berubah. Klik Tampilkan sebelum export.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        if (Export::where('user_id', auth()->id())->where('status', 'processing')->exists()) {
            Notification::make()
                ->title('Export Sedang Diproses')
                ->body('Tunggu export sebelumnya selesai sebelum memulai yang baru.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        $key = 'export:'.auth()->id();
        $maxAttempts = config('export.rate_limit');
        $decay = config('export.rate_decay_seconds');
        if (! app()->isLocal() && RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $wait = $seconds >= 3600
                ? ceil($seconds / 3600).' jam'
                : ceil($seconds / 60).' menit';
            Notification::make()
                ->title('Batas export tercapai')
                ->body("Maksimal {$maxAttempts} export per jam. Coba lagi dalam {$wait}.")
                ->persistent()->danger()
                ->send();

            return true;
        }

        RateLimiter::hit($key, $decay);

        return false;
    }

    private function notifyExportAlreadyProcessing(): void
    {
        Notification::make()
            ->title('Export Sedang Diproses')
            ->body('Request export lain sudah diproses lebih dahulu. Tunggu hingga selesai sebelum mencoba lagi.')
            ->duration(5000)
            ->warning()
            ->send();
    }

    public function submit(LaporanService $laporanService)
    {
        $this->form->getState();

        $requiresUnit = filled($this->data['unit_id'] ?? null);
        $filters = $this->validateReportFilters(requiresUnit: $requiresUnit);
        if (filled($filters['unit_id'] ?? null)) {
            [$this->columns, $this->tableData] = $laporanService->buildUnitData($filters);
        } else {
            $this->tableData = [];
        }
        $this->appliedFilters = $filters;
        $this->filtersDirty = false;

        $this->dispatch('laporan-loaded');
    }
}
