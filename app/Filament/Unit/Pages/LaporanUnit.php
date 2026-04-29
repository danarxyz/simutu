<?php

namespace App\Filament\Unit\Pages;

use Filament\Pages\Page;
use BackedEnum;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Concerns\InteractsWithForms;
use App\Models\Unit;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use App\Services\LaporanService;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\AtlRecord;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Hidden;

class LaporanUnit extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-presentation-chart-bar';
    protected string $view = 'filament.unit.pages.laporan-unit';
    protected static ?string $navigationLabel = 'Laporan Unit';
    protected static ?string $title = 'Laporan Unit';
    protected static ?string $slug = 'laporan-unit';
    protected static ?int $navigationSort = 3;

    public ?array $data = [];
    public array $columns = [];
    public array $tableData = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('unit_manager');
    }

    public function mount(): void
    {
        $this->form->fill([
            'unit_id' => auth()->user()->units->first()?->id,
            'tampilan_periode' => null,
            'dinamis' => null,
            'tahun' => (int)date('Y'),
        ]);
        $this->updateColumns();
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('export_pdf')
                    ->label('Export PDF')
                    ->icon('heroicon-m-document-arrow-down')
                    ->color('danger')
                    ->action(function () {
                        $unitId = $this->data['unit_id'] ?? auth()->user()->units->first()?->id;
                        if (!$unitId || !($this->data['tampilan_periode'] ?? null)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Pilih periode dulu ya')
                                ->body('Tentukan periode laporan yang ingin diekspor.')
                                ->warning()
                                ->send();
                            return;
                        }

                        ExportLaporanPdfJob::dispatch(
                            auth()->id(),
                            'unit',
                            array_merge($this->data, ['unit_id' => $unitId]),
                        );

                        \Filament\Notifications\Notification::make()
                            ->title('Sedang menyiapkan PDF...')
                            ->body('File akan muncul di notifikasi saat sudah siap.')
                            ->success()
                            ->send();
                    }),
                Action::make('export_excel')
                    ->label('Export Excel')
                    ->icon('heroicon-m-table-cells')
                    ->color('success')
                    ->action(function () {
                        $unitId = $this->data['unit_id'] ?? auth()->user()->units->first()?->id;
                        if (!$unitId || !($this->data['tampilan_periode'] ?? null)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Pilih periode dulu ya')
                                ->body('Tentukan periode laporan yang ingin diekspor.')
                                ->warning()
                                ->send();
                            return;
                        }

                        ExportLaporanExcelJob::dispatch(
                            auth()->id(),
                            'unit',
                            array_merge($this->data, ['unit_id' => $unitId]),
                        );

                        \Filament\Notifications\Notification::make()
                            ->title('Sedang menyiapkan Excel...')
                            ->body('File akan muncul di notifikasi saat sudah siap.')
                            ->success()
                            ->send();
                    }),
            ])
            ->label('Export')
            ->icon('heroicon-m-chevron-down')
            ->color('gray')
            ->button(),

            Action::make('sign_off')
                ->label('Tanda Tangani')
                ->icon('heroicon-m-pencil-square')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi Tanda Tangan')
                ->modalDescription('Dengan menandatangani ini, kamu memverifikasi bahwa data laporan unit sudah benar dan siap dikunci.')
                ->action(function () {
                    $user = auth()->user();
                    if (!$user->signature_path) {
                        \Filament\Notifications\Notification::make()
                            ->title('Tanda tangan belum diatur')
                            ->body('Yuk upload tanda tangan kamu dulu di menu Profil (pojok kanan atas).')
                            ->danger()
                            ->send();
                        return;
                    }

                    $unitId = $this->data['unit_id'] ?? null;
                    $periodeType = $this->data['tampilan_periode'] ?? null;
                    $val = (int)($this->data['dinamis'] ?? 1);
                    $tahun = (int)($this->data['tahun'] ?? date('Y'));

                    if (!$unitId || !$periodeType) {
                        \Filament\Notifications\Notification::make()
                            ->title('Pilih periode dulu ya')
                            ->body('Tentukan periode laporan sebelum menandatangani.')
                            ->warning()
                            ->send();
                        return;
                    }

                    $monthsToLock = match ($periodeType) {
                        'bulanan'  => [$val],
                        'triwulan' => [($val - 1) * 3 + 1, ($val - 1) * 3 + 2, ($val - 1) * 3 + 3],
                        'semester' => range(($val - 1) * 6 + 1, ($val - 1) * 6 + 6),
                        'tahunan'  => range(1, 12),
                        default    => [],
                    };

                    $book = \App\Models\Book::where('year', $tahun)->first();
                    if (!$book) return;

                    $updated = \App\Models\SubmissionPeriod::where('unit_id', $unitId)
                        ->where('book_id', $book->id)
                        ->whereIn('period_month', $monthsToLock)
                        ->where('period_year', $tahun)
                        ->where('is_open', true)
                        ->update([
                            'is_open' => false,
                            'locked_at' => now(),
                        ]);

                    if ($updated > 0) {
                        \Filament\Notifications\Notification::make()
                            ->title('Laporan berhasil dikunci!')
                            ->body('Periode ini sudah diverifikasi dan tidak bisa diubah lagi.')
                            ->success()
                            ->send();
                    } else {
                        \Filament\Notifications\Notification::make()
                            ->title('Sudah ditandatangani sebelumnya')
                            ->body('Periode ini sudah pernah dikunci. Tidak ada perubahan baru.')
                            ->info()
                            ->send();
                    }
                }),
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
                            ->label('Tampilan Periode')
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
                            ->label(fn (Get $get) => match ($get('tampilan_periode')) {
                                'bulanan' => 'Pilih Bulan',
                                'triwulan' => 'Pilih Triwulan',
                                'semester' => 'Pilih Semester',
                                default => 'Pilih'
                            })
                            ->options(fn (Get $get) => match ($get('tampilan_periode')) {
                                'bulanan' => [
                                    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 
                                    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 
                                    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                                ],
                                'triwulan' => [1 => 'TW 1', 2 => 'TW 2', 3 => 'TW 3', 4 => 'TW 4'],
                                'semester' => [1 => 'Semester 1', 2 => 'Semester 2'],
                                default => []
                            })
                            ->required(fn (Get $get) => $get('tampilan_periode') !== 'tahunan')
                            ->visible(fn (Get $get) => $get('tampilan_periode') !== 'tahunan')
                            ->live(),

                        Select::make('tahun')
                            ->label('Pilih Tahun')
                            ->options(function() {
                                $years = \App\Models\Book::pluck('year')->unique()->sortDesc()->toArray();
                                if (empty($years)) $years = [date('Y')];
                                return array_combine($years, $years);
                            })
                            ->default(date('Y'))
                            ->required()
                            ->live(),

                        // Baris ke-5: Tombol Tampilkan
                        Placeholder::make('action')
                            ->label('') // Label kosong agar sejajar
                            ->content(fn () => view('filament.admin.components.laporan-submit-button'))
                            ->alignEnd(),
                    ]),
            ]);
    }

    public function updatedData($value, $key)
    {
        $this->updateColumns();
    }

    protected function updateColumns(): void
    {
        $periodeType = $this->data['tampilan_periode'] ?? null;
        $val         = (int)($this->data['dinamis'] ?? 1);
        $allMonths   = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

        $this->columns = match ($periodeType) {
            'bulanan'  => [$allMonths[max(0, $val - 1)]],
            'triwulan' => array_slice($allMonths, ($val - 1) * 3, 3),
            'semester' => array_slice($allMonths, ($val - 1) * 6, 6),
            'tahunan'  => $allMonths,
            default    => [], // null / belum dipilih → kosong
        };
    }

    public function submit(LaporanService $laporanService)
    {
        $this->updateColumns();

        // Ambil unit yang dipilih (dehydrated akan mengambil value walau disabled)
        // Fallback aman ke unit user jika terjadi missing value
        $unitId = $this->data['unit_id'] ?? auth()->user()->units->first()?->id;
        $periodeType = $this->data['tampilan_periode'] ?? null;
        $val         = (int)($this->data['dinamis'] ?? 1);
        $tahun       = (int)($this->data['tahun'] ?? date('Y'));

        // Guard: unit dan periode wajib diisi
        if (!$unitId || !$periodeType) {
            $this->tableData = [];
            return;
        }

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $tahun))
            ->with(['bookIndicator.indicator'])
            ->get();

        $monthsToFetch = match ($periodeType) {
            'bulanan'  => [$val],
            'triwulan' => [($val - 1) * 3 + 1, ($val - 1) * 3 + 2, ($val - 1) * 3 + 3],
            'semester' => range(($val - 1) * 6 + 1, ($val - 1) * 6 + 6),
            'tahunan'  => range(1, 12),
            default    => [],
        };

        $this->tableData = [];

        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = $snapshot['target_type'] ?? 'maximize';
            $expectedFormat = $snapshot['expected_format'] ?? 'persentase';
            $symbol = $targetType === 'maximize' ? '≥' : '≤';

            $row = [
                'mapping_id' => $mapping->id,
                'kode' => 'IND-' . str_pad($indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'target_label' => $target !== null ? $symbol . ' ' . $target . ($expectedFormat === 'persentase' ? '%' : '') : '-',
                'target_value' => $target,
                'target_type' => $targetType,
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
            ];

            foreach ($monthsToFetch as $m) {
                $capaian = $laporanService->getCapaianBulanan($mapping->id, $tahun, $m);
                $row['data_bulanan'][$m] = $capaian;
                $row['total_n'] += $capaian['total_n'];
                $row['total_d'] += $capaian['total_d'];
            }
            
            if ($row['total_d'] > 0) {
                // Konsep Capaian = SUM(N)/SUM(D)*100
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
    }

    public function fillAtlAction(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('fillAtl')
            ->modalHeading(function (array $arguments): string {
                $bulan = \Carbon\Carbon::createFromDate(
                    $arguments['period_year'] ?? date('Y'),
                    $arguments['period_month'] ?? date('n'),
                    1
                )->locale('id')->isoFormat('MMMM YYYY');
                return "Analisa {$bulan}";
            })
            ->modalDescription(function (array $arguments): string {
                $mapping = \App\Models\IndicatorUnitMapping::with('bookIndicator.indicator')
                    ->find($arguments['mapping_id'] ?? null);
                return $mapping?->bookIndicator?->indicator?->judul_indikator ?? '';
            })
            ->form([
                Hidden::make('mapping_id'),
                Hidden::make('period_month'),
                Hidden::make('period_year'),
                Textarea::make('root_cause')
                    ->label('Menurut kamu, apa yang menyebabkan ini?')
                    ->required()
                    ->rows(3),
                Textarea::make('action_plan')
                    ->label('Langkah perbaikannya?')
                    ->required()
                    ->rows(3),
            ])
            ->fillForm(function (array $arguments) {
                $record = AtlRecord::where([
                    'mapping_id' => $arguments['mapping_id'],
                    'period_month' => $arguments['period_month'],
                    'period_year' => $arguments['period_year'],
                ])->first();

                return [
                    'mapping_id' => $arguments['mapping_id'],
                    'period_month' => $arguments['period_month'],
                    'period_year' => $arguments['period_year'],
                    'root_cause' => $record?->root_cause,
                    'action_plan' => $record?->action_plan,
                ];
            })
            ->action(function (array $data) {
                AtlRecord::updateOrCreate(
                    [
                        'mapping_id' => $data['mapping_id'],
                        'period_month' => $data['period_month'],
                        'period_year' => $data['period_year'],
                    ],
                    [
                        'root_cause' => $data['root_cause'],
                        'action_plan' => $data['action_plan'],
                        'status' => 'submitted',
                        'submitted_by' => auth()->id(),
                        'submitted_at' => now(),
                    ]
                );
                \Filament\Notifications\Notification::make()->success()->title('Analisa tersimpan, terima kasih!')->send();
            });
    }
}
