<?php

namespace App\Filament\Unit\Pages;

use App\Enums\RecordStatus;
use App\Enums\TargetType;
use App\Filament\Concerns\HasIndicatorTrend;
use App\Filament\Concerns\ValidatesReportFilters;
use App\Filament\Unit\Resources\PdsaRecordResource;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use App\Models\User;
use App\Services\ExportCreationService;
use App\Services\LaporanService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class LaporanUnit extends Page implements HasForms
{
    use HasIndicatorTrend;
    use InteractsWithForms;
    use ValidatesReportFilters;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected string $view = 'filament.unit.pages.laporan-unit';

    protected static ?string $navigationLabel = 'Laporan Unit';

    protected static ?string $title = 'Laporan Unit';

    protected static ?string $slug = 'laporan-unit';

    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';

    protected static ?int $navigationSort = 20;

    #[Url]
    public ?array $data = [];

    public array $columns = [];

    public array $tableData = [];

    /**
     * Filter laporan yang sedang tampil (hasil validasi saat Tampilkan). Ekspor
     * memakai ini, bukan isian form yang bisa berubah atau dibuat-buat dari browser.
     */
    #[Locked]
    public array $appliedFilters = [];

    public bool $filtersDirty = true;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
    }

    public function mount(): void
    {
        $this->form->fill(array_merge([
            'unit_id' => auth()->user()->units->first()?->id,
            'tampilan_periode' => null,
            'dinamis' => null,
            'tahun' => (int) date('Y'),
        ], $this->data ?? []));
        $this->updateColumns();

        if (! empty($this->data['unit_id']) && ! empty($this->data['tampilan_periode'])) {
            $this->submit(app(LaporanService::class));
        }
    }

    private function resolveOwnedUnitId(?int $unitId): int
    {
        $user = auth()->user();
        $ownedIds = $user->units->pluck('id');

        if ($unitId && $ownedIds->contains($unitId)) {
            return $unitId;
        }

        return $ownedIds->first() ?? abort(403);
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

                        $unitId = $this->resolveOwnedUnitId((int) ($this->appliedFilters['unit_id'] ?? 0));
                        $filters = array_merge($this->appliedFilters, ['unit_id' => $unitId]);
                        $export = app(ExportCreationService::class)->create(
                            auth()->id(),
                            'laporan_unit_pdf',
                            $filters,
                        );

                        if (! $export) {
                            $this->notifyExportAlreadyProcessing();

                            return;
                        }

                        ExportLaporanPdfJob::dispatch(auth()->id(), $export->id, 'unit', $filters);

                        Notification::make()
                            ->title('Ekspor Sedang Diproses')
                            ->body('Ekspor sedang diproses, silakan cek Riwayat Ekspor.')
                            ->success()
                            ->send();

                        session()->flash('export_started', $export->id);
                        $this->redirect(url('/unit/export-history'));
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

                        $unitId = $this->resolveOwnedUnitId((int) ($this->appliedFilters['unit_id'] ?? 0));
                        $filters = array_merge($this->appliedFilters, ['unit_id' => $unitId]);
                        $export = app(ExportCreationService::class)->create(
                            auth()->id(),
                            'laporan_unit_excel',
                            $filters,
                        );

                        if (! $export) {
                            $this->notifyExportAlreadyProcessing();

                            return;
                        }

                        ExportLaporanExcelJob::dispatch(auth()->id(), $export->id, 'unit', $filters);

                        Notification::make()
                            ->title('Ekspor Sedang Diproses')
                            ->body('Ekspor sedang diproses, silakan cek Riwayat Ekspor.')
                            ->success()
                            ->send();

                        session()->flash('export_started', $export->id);
                        $this->redirect(url('/unit/export-history'));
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
                            ->label('Unit Kerja')
                            ->options(auth()->user()->units->pluck('name', 'id'))
                            ->default(fn () => auth()->user()->units->first()?->id)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),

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

                        // Baris ke-5: Tombol Tampilkan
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
        return $this->reportFiltersComplete(requiresUnit: true);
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
            $this->validateReportFilters(
                requiresUnit: true,
                allowedUnitIds: auth()->user()->units->pluck('id')->map(fn ($id) => (int) $id)->all(),
            );
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Filter Belum Lengkap')
                ->body('Pilih unit dan periode, lalu tampilkan laporan terlebih dahulu.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        if (empty($this->tableData)) {
            Notification::make()
                ->title('Tampilkan laporan dulu')
                ->body('Klik Tampilkan sebelum export.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        if ($this->filtersDirty) {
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
                ->body('Tunggu export sebelumnya selesai.')
                ->duration(5000)->warning()
                ->send();

            return true;
        }

        $key = 'export:'.auth()->id();
        $maxAttempts = config('export.rate_limit');
        $decay = config('export.rate_decay_seconds');
        if (! app()->isLocal() && RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $wait = $seconds >= 3600 ? ceil($seconds / 3600).' jam' : ceil($seconds / 60).' menit';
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

        $filters = $this->validateReportFilters(
            requiresUnit: true,
            allowedUnitIds: auth()->user()->units->pluck('id')->map(fn ($id) => (int) $id)->all(),
        );
        $this->updateColumns();

        $unitId = $this->resolveOwnedUnitId((int) $filters['unit_id']);
        $this->appliedFilters = array_merge($filters, ['unit_id' => $unitId]);
        $periodeType = $filters['tampilan_periode'];
        $val = (int) ($filters['dinamis'] ?? 1);
        $tahun = (int) $filters['tahun'];
        $this->filtersDirty = false;

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $tahun))
            ->with(['bookIndicator.indicator'])
            ->get();

        $monthsToFetch = match ($periodeType) {
            'bulanan' => [$val],
            'triwulan' => [($val - 1) * 3 + 1, ($val - 1) * 3 + 2, ($val - 1) * 3 + 3],
            'semester' => range(($val - 1) * 6 + 1, ($val - 1) * 6 + 6),
            'tahunan' => range(1, 12),
            default => [],
        };

        $this->tableData = [];

        // Isi cache capaian sekaligus per bulan supaya loop di bawah tidak
        // meng-query tiap indikator satu per satu (pola sama dengan buildUnitData).
        $mappingIds = $mappings->pluck('id')->all();
        foreach ($monthsToFetch as $m) {
            $laporanService->getCapaianBulananBulk($mappingIds, $tahun, $m);
        }

        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = $snapshot['target_type'] ?? 'maximize';
            $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

            $row = [
                'mapping_id' => $mapping->id,
                'kode' => 'IND-'.str_pad((string) $indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'target_label' => $satuan->targetLabel($target, TargetType::from($targetType), BookIndicator::resolveBolehLebih($snapshot)),
                'target_value' => $target,
                'target_type' => $targetType,
                'satuan' => $satuan->value,
                'is_absolute' => $satuan->isAbsolute(),
                'satuan_suffix' => $satuan->suffix(),
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
            ];

            $bulanDenganData = 0;
            foreach ($monthsToFetch as $m) {
                $capaian = $laporanService->getCapaianBulanan($mapping->id, $tahun, $m);
                $row['data_bulanan'][$m] = $capaian;
                $row['total_n'] += $capaian['total_n'];
                $row['total_d'] += $capaian['total_d'];
                if ($capaian['capaian_persen'] !== null) {
                    $bulanDenganData++;
                }
            }

            // Indikator hitungan sah bernilai 0, jadi total_d tidak bisa dipakai
            // sebagai penanda "ada data"; pakai jumlah bulan yang terisi.
            $row['akumulasi_capaian'] = $bulanDenganData > 0
                ? $satuan->hitung((float) $row['total_n'], (float) $row['total_d'])
                : null;

            if ($row['akumulasi_capaian'] !== null) {
                $row['akumulasi_status'] = $target !== null
                    ? (TargetType::from($targetType)->isAchieved($row['akumulasi_capaian'], $target) ? 'Tercapai' : 'Tidak Tercapai')
                    : null;
            } else {
                $row['akumulasi_status'] = null;
            }

            $row['akumulasi_label'] = $satuan->format($row['akumulasi_capaian']);

            $this->tableData[] = $row;
        }

        if ($periodeType === 'triwulan') {
            $pdsaRecords = PdsaRecord::withoutGlobalScopes()
                ->whereIn('mapping_id', $mappings->pluck('id'))
                ->where('trigger_quarter', $val)
                ->where('trigger_year_start', $tahun)
                ->get()
                ->keyBy('mapping_id');

            $this->tableData = collect($this->tableData)
                ->map(function (array $row) use ($pdsaRecords): array {
                    $record = $pdsaRecords->get($row['mapping_id']);
                    $isEditable = $record && in_array($record->status, ['pending', 'returned'], true);

                    $row['pdsa_action'] = $record ? [
                        'url' => PdsaRecordResource::getUrl('edit', ['record' => $record]),
                        'label' => $isEditable ? 'Isi PDSA' : 'Lihat PDSA',
                        'icon' => $isEditable ? 'heroicon-m-pencil-square' : 'heroicon-m-document-text',
                        'color' => $isEditable ? 'warning' : 'primary',
                    ] : null;

                    return $row;
                })
                ->all();
        }
    }

    protected function getViewData(): array
    {
        return ['atlStatuses' => $this->atlStatuses()];
    }

    /**
     * Status ATL seluruh sel tabel dalam satu query. Dihitung saat render supaya
     * langsung segar setelah aksi isi ATL. MappingUnitScope tetap berlaku.
     *
     * @return array<int, array<int, RecordStatus|null>> [mapping_id][bulan]
     */
    private function atlStatuses(): array
    {
        if ($this->tableData === []) {
            return [];
        }

        $records = AtlRecord::query()
            ->whereIn('mapping_id', array_column($this->tableData, 'mapping_id'))
            ->where('period_year', (int) ($this->appliedFilters['tahun'] ?? date('Y')))
            ->get(['mapping_id', 'period_month', 'status']);

        $statuses = [];
        foreach ($records as $record) {
            $statuses[$record->mapping_id][$record->period_month] = $record->status;
        }

        return $statuses;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function guardAtlTarget(array $data): bool
    {
        $month = (int) ($data['period_month'] ?? 0);
        $year = (int) ($data['period_year'] ?? 0);

        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            Notification::make()
                ->title('Analisa tidak disimpan: periode tidak valid')
                ->body('Bulan atau tahun pada analisa ini tidak dikenali. Muat ulang halaman, lalu buka kembali analisa dari tabel.')
                ->danger()->send();

            return false;
        }

        $owned = IndicatorUnitMapping::withoutGlobalScopes()
            ->whereKey((int) ($data['mapping_id'] ?? 0))
            ->whereIn('unit_id', auth()->user()->units->pluck('id'))
            ->exists();

        if (! $owned) {
            Notification::make()
                ->title('Analisa tidak disimpan: indikator bukan milik unit Anda')
                ->body('Analisa hanya bisa diisi untuk indikator unit Anda sendiri. Muat ulang halaman, lalu pilih indikator dari tabel unit Anda.')
                ->danger()->send();
        }

        return $owned;
    }

    private function resolveAtlRecord(array $arguments): ?AtlRecord
    {
        return AtlRecord::where([
            'mapping_id' => $arguments['mapping_id'],
            'period_month' => $arguments['period_month'],
            'period_year' => $arguments['period_year'],
        ])->first();
    }

    public function fillAtlAction(): Action
    {
        return Action::make('fillAtl')
            ->modalHeading(function (array $arguments): string {
                $bulan = Carbon::createFromDate(
                    $arguments['period_year'] ?? date('Y'),
                    $arguments['period_month'] ?? date('n'),
                    1
                )->locale('id')->isoFormat('MMMM YYYY');

                $status = $this->resolveAtlRecord($arguments)?->status ?? 'pending';

                return match ($status) {
                    'returned' => "Perbaiki Analisa — {$bulan}",
                    'submitted' => "Analisa Terkirim — {$bulan}",
                    'reviewed' => "Analisa Diverifikasi — {$bulan}",
                    default => "Isi Analisa — {$bulan}",
                };
            })
            ->modalDescription(function (array $arguments): string {
                $mapping = IndicatorUnitMapping::with('bookIndicator.indicator')
                    ->find($arguments['mapping_id'] ?? null);

                return $mapping?->bookIndicator?->indicator?->judul_indikator ?? '';
            })
            ->form(function (array $arguments): array {
                $record = $this->resolveAtlRecord($arguments);
                $status = $record?->status ?? 'pending';
                $readOnly = in_array($status, ['submitted', 'reviewed']);

                $noticeHtml = match ($status) {
                    'pending' => '<div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-300">
                                    Indikator ini tidak mencapai target bulan ini. Tuliskan analisa penyebab dan rencana tindak lanjutnya.
                                 </div>',
                    'returned' => '<div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                                    Admin mengembalikan analisa ini karena ada yang perlu diperbaiki. Tinjau kembali isian di bawah, lalu kirim ulang.
                                  </div>',
                    'submitted' => '<div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-300">
                                      Analisa sudah terkirim dan sedang dalam proses tinjauan admin. Tidak dapat diubah sampai ada keputusan.
                                    </div>',
                    'reviewed' => '<div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300">
                                     Analisa ini sudah ditinjau dan diverifikasi oleh admin. Tidak diperlukan tindakan lebih lanjut.
                                   </div>',
                    default => '',
                };

                return [
                    Hidden::make('mapping_id'),
                    Hidden::make('period_month'),
                    Hidden::make('period_year'),
                    View::make('filament.schemas.atl-status-notice')
                        ->viewData(['html' => $noticeHtml]),
                    Textarea::make('root_cause')
                        ->label('Penyebab')
                        ->required(! $readOnly)
                        ->disabled($readOnly)
                        ->rows(3),
                    Textarea::make('action_plan')
                        ->label('Rencana tindak lanjut')
                        ->required(! $readOnly)
                        ->disabled($readOnly)
                        ->rows(3),
                ];
            })
            ->fillForm(function (array $arguments): array {
                $record = $this->resolveAtlRecord($arguments);

                return [
                    'mapping_id' => $arguments['mapping_id'],
                    'period_month' => $arguments['period_month'],
                    'period_year' => $arguments['period_year'],
                    'root_cause' => $record?->root_cause,
                    'action_plan' => $record?->action_plan,
                ];
            })
            ->modalSubmitAction(function (array $arguments) {
                $status = $this->resolveAtlRecord($arguments)?->status ?? 'pending';

                return in_array($status, ['submitted', 'reviewed']) ? false : null;
            })
            ->action(function (array $data) {
                // mapping_id dan periode datang dari browser lewat field tersembunyi.
                // Pastikan indikatornya milik unit pengguna sebelum menulis ATL.
                if (! $this->guardAtlTarget($data)) {
                    return;
                }

                $record = $this->resolveAtlRecord($data);

                if ($record && in_array($record->status, [RecordStatus::Submitted, RecordStatus::Reviewed])) {
                    Notification::make()
                        ->title('Analisa tidak diubah')
                        ->body($record->status === RecordStatus::Reviewed
                            ? 'Analisa ini sudah ditinjau admin sehingga tidak bisa diubah lagi.'
                            : 'Analisa ini sudah dikirim dan sedang menunggu tinjauan admin, jadi tidak bisa diubah.')
                        ->warning()->send();

                    return;
                }

                AtlRecord::updateOrCreate(
                    [
                        'mapping_id' => $data['mapping_id'],
                        'period_month' => $data['period_month'],
                        'period_year' => $data['period_year'],
                    ],
                    [
                        'root_cause' => $data['root_cause'],
                        'action_plan' => $data['action_plan'],
                        'status' => RecordStatus::Submitted,
                        'submitted_by' => auth()->id(),
                        'submitted_at' => now(),
                    ]
                );

                Notification::make()
                    ->title('Analisa tersimpan')
                    ->body('Analisa kamu sudah dikirim dan akan segera ditinjau oleh admin.')
                    ->duration(3000)->success()
                    ->send();
            });
    }
}
