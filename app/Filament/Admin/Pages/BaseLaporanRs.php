<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\InLaporanMenu;
use App\Filament\Concerns\HasRsIndicatorTrend;
use App\Filament\Concerns\ValidatesReportFilters;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Book;
use App\Models\Export;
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

abstract class BaseLaporanRs extends Page implements HasForms
{
    use HasRsIndicatorTrend;
    use InLaporanMenu;
    use InteractsWithForms;
    use ValidatesReportFilters;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected string $view = 'filament.admin.pages.laporan-rs';

    protected static \UnitEnum|string|null $navigationGroup = 'Laporan';

    // Child classes must override this:
    protected string $layerFilter = 'nasional';

    #[Url]
    public ?array $data = [];

    public array $columns = [];

    /**
     * Filter laporan yang sedang tampil. Baris laporan sengaja tidak disimpan
     * sebagai properti publik: untuk IMP Unit tahunan ukurannya ratusan KB dan
     * ikut bolak-balik di setiap request Livewire.
     */
    #[Locked]
    public array $appliedFilters = [];

    public bool $filtersDirty = true;

    public array $defaultReportPeriod = [];

    public function mount(): void
    {
        $defaultPeriod = app(LatestValidatedReportPeriod::class)->resolve();
        $this->defaultReportPeriod = $defaultPeriod;

        $this->form->fill(array_merge([
            'tampilan_periode' => 'bulanan',
            'dinamis' => $defaultPeriod['month'],
            'tahun' => $defaultPeriod['year'],
        ], $this->data ?? []));
        $this->updateColumns();

        if (! empty($this->data['tampilan_periode'])) {
            $this->submit();
        }
    }

    /** Dibangun sekali per request dari filter yang terakhir ditampilkan. */
    #[Computed]
    public function tableData(): array
    {
        if ($this->appliedFilters === []) {
            return [];
        }

        return app(LaporanService::class)->buildRsData($this->appliedFilters, $this->layerFilter)[1];
    }

    protected function getViewData(): array
    {
        return ['tableData' => $this->tableData];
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

                        $export = app(ExportCreationService::class)->create(
                            auth()->id(),
                            'laporan_rs_pdf',
                            array_merge($this->appliedFilters, ['layer_filter' => $this->layerFilter]),
                        );

                        if (! $export) {
                            $this->notifyExportAlreadyProcessing();

                            return;
                        }

                        ExportLaporanPdfJob::dispatch(
                            auth()->id(),
                            $export->id,
                            'rs',
                            $this->appliedFilters,
                            $this->layerFilter,
                        );

                        Notification::make()
                            ->title('Ekspor Sedang Diproses')
                            ->body('Ekspor sedang diproses, silakan cek Riwayat Ekspor.')
                            ->success()
                            ->send();

                        session()->flash('export_started', $export->id);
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

                        $export = app(ExportCreationService::class)->create(
                            auth()->id(),
                            'laporan_rs_excel',
                            array_merge($this->appliedFilters, ['layer_filter' => $this->layerFilter]),
                        );

                        if (! $export) {
                            $this->notifyExportAlreadyProcessing();

                            return;
                        }

                        ExportLaporanExcelJob::dispatch(
                            auth()->id(),
                            $export->id,
                            'rs',
                            $this->appliedFilters,
                            $this->layerFilter,
                        );

                        Notification::make()
                            ->title('Ekspor Sedang Diproses')
                            ->body('Ekspor sedang diproses, silakan cek Riwayat Ekspor.')
                            ->success()
                            ->send();

                        session()->flash('export_started', $export->id);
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
                Grid::make(4)
                    ->schema([
                        Select::make('tampilan_periode')
                            ->label('1. Tampilan Periode')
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
                            ->label(fn (Get $get) => '2. '.match ($get('tampilan_periode')) {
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
                            ->label('3. Pilih Tahun')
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
        return $this->reportFiltersComplete();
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
            default => [],
        };
    }

    private function guardExport(): bool
    {
        try {
            $this->validateReportFilters();
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Filter Belum Lengkap')
                ->body('Pilih periode dan tampilkan laporan terlebih dahulu.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        if ($this->filtersDirty || empty($this->tableData)) {
            Notification::make()
                ->title('Tampilkan laporan dulu')
                ->body('Filter berubah. Klik Tampilkan sebelum export.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        // Tanpa pengecualian lokal: ExportCreationService::create() menolak export
        // kedua di semua environment, jadi pengecualian di sini hanya menunda
        // pesan yang sama sampai setelah klik.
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

    public function submit()
    {
        $this->form->getState();

        $this->appliedFilters = $this->validateReportFilters();
        unset($this->tableData);
        $this->updateColumns();
        $this->filtersDirty = false;

        $this->dispatch('laporan-loaded');
    }
}
