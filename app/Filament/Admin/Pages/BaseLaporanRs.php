<?php

namespace App\Filament\Admin\Pages;

use App\Enums\ExportStatus;
use App\Filament\Concerns\ValidatesReportFilters;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Services\LaporanService;
use BackedEnum;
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
use Livewire\Attributes\Url;

abstract class BaseLaporanRs extends Page implements HasForms
{
    use InteractsWithForms;
    use ValidatesReportFilters;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-presentation-chart-bar';
    protected string $view = 'filament.admin.pages.laporan-rs';
    protected static \UnitEnum|string|null $navigationGroup = 'Laporan';
    
    // Child classes must override this:
    protected string $layerFilter = 'nasional';

    #[Url]
    public ?array $data = [];
    public array $columns = [];
    public array $tableData = [];
    public bool $filtersDirty = true;

    public function mount(): void
    {
        $this->form->fill(array_merge([
            'tampilan_periode' => null,
            'dinamis' => null,
            'tahun' => (int)date('Y'),
        ], $this->data ?? []));
        $this->updateColumns();

        if (!empty($this->data['tampilan_periode'])) {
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
                        if ($this->guardExport()) return;

                        $export = Export::create([
                            'user_id' => auth()->id(),
                            'type'    => 'laporan_rs_pdf',
                            'status'  => ExportStatus::Processing,
                            'filters' => array_merge($this->data, ['layer_filter' => $this->layerFilter]),
                        ]);

                        ExportLaporanPdfJob::dispatch(
                            auth()->id(),
                            $export->id,
                            'rs',
                            $this->data,
                            $this->layerFilter,
                        );

                        \Filament\Notifications\Notification::make()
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
                        if ($this->guardExport()) return;

                        $export = Export::create([
                            'user_id' => auth()->id(),
                            'type'    => 'laporan_rs_excel',
                            'status'  => ExportStatus::Processing,
                            'filters' => array_merge($this->data, ['layer_filter' => $this->layerFilter]),
                        ]);

                        ExportLaporanExcelJob::dispatch(
                            auth()->id(),
                            $export->id,
                            'rs',
                            $this->data,
                            $this->layerFilter,
                        );

                        \Filament\Notifications\Notification::make()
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
                            ->label(fn (Get $get) => '2. ' . match ($get('tampilan_periode')) {
                                'bulanan' => 'Pilih Bulan',
                                'triwulan' => 'Pilih Triwulan',
                                'semester' => 'Pilih Semester',
                                default => 'Pilih Periode'
                            })
                            ->placeholder(fn (Get $get) => blank($get('tampilan_periode')) ? 'Pilih periode dulu' : '-')
                            ->options(fn (Get $get) => match ($get('tampilan_periode')) {
                                'bulanan' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F')])->all(),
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
                            ->options(function() {
                                $years = \App\Models\Book::availableYears();
                                if (empty($years)) $years = [date('Y') => date('Y')];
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
        $val         = (int)($this->data['dinamis'] ?? 1);
        $allMonths   = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

        $this->columns = match ($periodeType) {
            'bulanan'  => $val >= 1 && $val <= 12 ? [$allMonths[$val - 1]] : [],
            'triwulan' => $val >= 1 && $val <= 4 ? array_slice($allMonths, ($val - 1) * 3, 3) : [],
            'semester' => $val >= 1 && $val <= 2 ? array_slice($allMonths, ($val - 1) * 6, 6) : [],
            'tahunan'  => $allMonths,
            default    => [],
        };
    }

    private function guardExport(): bool
    {
        try {
            $this->validateReportFilters();
        } catch (\Illuminate\Validation\ValidationException $e) {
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

        if (!app()->isLocal() && Export::where('user_id', auth()->id())->where('status', 'processing')->exists()) {
            Notification::make()
                ->title('Export Sedang Diproses')
                ->body('Tunggu export sebelumnya selesai sebelum memulai yang baru.')
                ->duration(5000)->warning()
                ->send();
            return true;
        }

        $key       = 'export:' . auth()->id();
        $maxAttempts = config('export.rate_limit');
        $decay       = config('export.rate_decay_seconds');
        if (!app()->isLocal() && RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $wait = $seconds >= 3600
                ? ceil($seconds / 3600) . ' jam'
                : ceil($seconds / 60) . ' menit';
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

    public function submit(LaporanService $laporanService)
    {
        $this->form->getState();

        $filters = $this->validateReportFilters();
        $this->updateColumns();
        $periodeType = $filters['tampilan_periode'];
        $val         = (int)($filters['dinamis'] ?? 1);
        $tahun       = (int)$filters['tahun'];
        $this->filtersDirty = false;

        // Get all book indicators for this layer in the active book for the selected year
        $bookIndicators = BookIndicator::whereHas('book', fn ($q) => $q->where('year', $tahun))
            ->whereHas('indicator', fn ($q) => $q->where('layer', $this->layerFilter))
            ->with(['indicator', 'mappings.unit'])
            ->get();

        $monthsToFetch = match ($periodeType) {
            'bulanan'  => [$val],
            'triwulan' => [($val - 1) * 3 + 1, ($val - 1) * 3 + 2, ($val - 1) * 3 + 3],
            'semester' => range(($val - 1) * 6 + 1, ($val - 1) * 6 + 6),
            'tahunan'  => range(1, 12),
            default    => [],
        };

        $this->tableData = [];

        foreach ($bookIndicators as $bi) {
            $indicator = $bi->indicator;
            $snapshot = $bi->snapshot_data ?? [];
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = $snapshot['target_type'] ?? 'maximize';
            $expectedFormat = $snapshot['expected_format'] ?? 'persentase';
            $symbol = $targetType === 'maximize' ? '≥' : '≤';

            $row = [
                'book_indicator_id' => $bi->id,
                'kode' => 'IND-' . str_pad((string) $indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'kategori' => $indicator->layer,
                'target_label' => $target !== null ? $symbol . ' ' . $target . ($expectedFormat === 'persentase' ? '%' : '') : '-',
                'target_value' => $target,
                'target_type' => $targetType,
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
                'units' => []
            ];

            foreach ($monthsToFetch as $m) {
                $row['data_bulanan'][$m] = ['total_n' => 0, 'total_d' => 0, 'capaian_persen' => null, 'status' => null];
            }

            // Unit breakdowns
            foreach ($bi->mappings as $mapping) {
                $unitRow = [
                    'unit_name' => $mapping->unit->name,
                    'data_bulanan' => [],
                    'total_n' => 0,
                    'total_d' => 0,
                ];

                foreach ($monthsToFetch as $m) {
                    $capaian = $laporanService->getCapaianBulanan($mapping->id, $tahun, $m);
                    $unitRow['data_bulanan'][$m] = $capaian;
                    $unitRow['total_n'] += $capaian['total_n'];
                    $unitRow['total_d'] += $capaian['total_d'];

                    // Aggregate to RS level
                    $row['data_bulanan'][$m]['total_n'] += $capaian['total_n'];
                    $row['data_bulanan'][$m]['total_d'] += $capaian['total_d'];
                }

                // Calculate unit accumulation
                if ($unitRow['total_d'] > 0) {
                    $unitRow['akumulasi_capaian'] = round(($unitRow['total_n'] / $unitRow['total_d']) * 100, 2);
                    $unitAchieved = false;
                    if ($target !== null) {
                        $unitAchieved = $targetType === 'maximize' ? $unitRow['akumulasi_capaian'] >= $target : $unitRow['akumulasi_capaian'] <= $target;
                    }
                    $unitRow['akumulasi_status'] = $unitAchieved ? 'Tercapai' : 'Tidak Tercapai';
                } else {
                    $unitRow['akumulasi_capaian'] = null;
                    $unitRow['akumulasi_status'] = null;
                }

                $row['units'][] = $unitRow;
            }

            // Calculate RS monthly percentage
            foreach ($monthsToFetch as $m) {
                $n = $row['data_bulanan'][$m]['total_n'];
                $d = $row['data_bulanan'][$m]['total_d'];
                if ($d > 0) {
                    $p = round(($n / $d) * 100, 2);
                    $status = false;
                    if ($target !== null) {
                        $status = $targetType === 'maximize' ? $p >= $target : $p <= $target;
                    }
                    $row['data_bulanan'][$m]['capaian_persen'] = $p;
                    $row['data_bulanan'][$m]['status'] = $status ? 'Tercapai' : 'Tidak Tercapai';
                } else {
                    $row['data_bulanan'][$m]['capaian_persen'] = null;
                    $row['data_bulanan'][$m]['status'] = null;
                }
                
                $row['total_n'] += $n;
                $row['total_d'] += $d;
            }
            
            // Calculate RS accumulation
            if ($row['total_d'] > 0) {
                $row['akumulasi_capaian'] = round(($row['total_n'] / $row['total_d']) * 100, 2);
                
                $isAchieved = false;
                if ($target !== null) {
                    if ($targetType === 'maximize') {
                        $isAchieved = $row['akumulasi_capaian'] >= $target;
                    } else {
                        $isAchieved = $row['akumulasi_capaian'] <= $target;
                    }
                }
                $row['akumulasi_status'] = $isAchieved ? 'Tercapai' : 'Tidak Tercapai';
            } else {
                $row['akumulasi_capaian'] = null;
                $row['akumulasi_status'] = null;
            }

            $this->tableData[] = $row;
        }

        $this->dispatch('laporan-loaded');
    }
}
