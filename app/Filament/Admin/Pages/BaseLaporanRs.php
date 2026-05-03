<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use BackedEnum;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use App\Services\LaporanService;
use App\Models\BookIndicator;
use App\Models\Book;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Export;

abstract class BaseLaporanRs extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-presentation-chart-bar';
    protected string $view = 'filament.admin.pages.laporan-rs';
    protected static \UnitEnum|string|null $navigationGroup = 'Laporan Rumah Sakit';
    
    // Child classes must override this:
    protected string $layerFilter = 'nasional';

    public ?array $data = [];
    public array $columns = [];
    public array $tableData = [];

    public function mount(): void
    {
        $this->form->fill([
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
                    ->form([
                        \Filament\Forms\Components\Toggle::make('include_signature')
                            ->label('Sertakan Tanda Tangan')
                            ->live(),
                        \Filament\Forms\Components\Select::make('signer_id')
                            ->label('Penandatangan')
                            ->options(\App\Models\User::whereNotNull('signature_path')->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('include_signature')),
                        \Filament\Forms\Components\TextInput::make('signer_password')
                            ->label('Password Penandatangan')
                            ->password()
                            ->required()
                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('include_signature')),
                    ])
                    ->action(function (array $data) {
                        if (Export::where('user_id', auth()->id())->where('status', 'processing')->exists()) {
                            \Filament\Notifications\Notification::make()
                                ->title('Export Sedang Diproses')
                                ->body('Tunggu export sebelumnya selesai sebelum memulai yang baru.')
                                ->warning()
                                ->send();
                            return;
                        }

                        $includeSignature = $data['include_signature'] ?? false;
                        $signerId = $data['signer_id'] ?? null;
                        $password = $data['signer_password'] ?? null;
                        $verifiedSignerId = null;

                        if ($includeSignature && $signerId && $password) {
                            $signer = \App\Models\User::find($signerId);
                            if (!$signer || !\Illuminate\Support\Facades\Auth::guard()->validate(['username' => $signer->username, 'password' => $password])) {
                                \Filament\Notifications\Notification::make()
                                    ->title('Kredensial Tidak Valid')
                                    ->body('Password penandatangan yang Anda masukkan salah.')
                                    ->danger()
                                    ->send();
                                return;
                            }
                            $verifiedSignerId = $signer->id;
                        }

                        if (!($this->data['tampilan_periode'] ?? null)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Filter Belum Lengkap')
                                ->body('Pilih periode dan tampilkan laporan terlebih dahulu.')
                                ->warning()
                                ->send();
                            return;
                        }

                        $export = Export::create([
                            'user_id' => auth()->id(),
                            'type'    => 'laporan_rs_pdf',
                            'status'  => 'processing',
                            'filters' => array_merge($this->data, ['layer_filter' => $this->layerFilter]),
                        ]);

                        ExportLaporanPdfJob::dispatch(
                            auth()->id(),
                            $export->id,
                            'rs',
                            $this->data,
                            $this->layerFilter,
                            $verifiedSignerId,
                        );

                        \Filament\Notifications\Notification::make()
                            ->title('Export PDF Dimulai')
                            ->body('File akan muncul di notifikasi bell saat selesai.')
                            ->success()
                            ->send();
                    }),
                Action::make('export_excel')
                    ->label('Export Excel')
                    ->icon('heroicon-m-table-cells')
                    ->color('success')
                    ->action(function () {
                        if (Export::where('user_id', auth()->id())->where('status', 'processing')->exists()) {
                            \Filament\Notifications\Notification::make()
                                ->title('Export Sedang Diproses')
                                ->body('Tunggu export sebelumnya selesai sebelum memulai yang baru.')
                                ->warning()
                                ->send();
                            return;
                        }

                        if (!($this->data['tampilan_periode'] ?? null)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Filter Belum Lengkap')
                                ->body('Pilih periode dan tampilkan laporan terlebih dahulu.')
                                ->warning()
                                ->send();
                            return;
                        }

                        $export = Export::create([
                            'user_id' => auth()->id(),
                            'type'    => 'laporan_rs_excel',
                            'status'  => 'processing',
                            'filters' => $this->data,
                        ]);

                        ExportLaporanExcelJob::dispatch(
                            auth()->id(),
                            $export->id,
                            'rs',
                            $this->data,
                            $this->layerFilter,
                        );

                        \Filament\Notifications\Notification::make()
                            ->title('Export Excel Dimulai')
                            ->body('File akan muncul di notifikasi bell saat selesai.')
                            ->success()
                            ->send();
                    }),
            ])
            ->label('Export')
            ->icon('heroicon-m-chevron-down')
            ->color('gray')
            ->button(),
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

                        Placeholder::make('action')
                            ->label('')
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
            default    => [],
        };
    }

    public function submit(LaporanService $laporanService)
    {
        $this->updateColumns();
        $periodeType = $this->data['tampilan_periode'] ?? null;
        $val         = (int)($this->data['dinamis'] ?? 1);
        $tahun       = (int)($this->data['tahun'] ?? date('Y'));

        if (!$periodeType) {
            $this->tableData = [];
            return;
        }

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
                'kode' => 'IND-' . str_pad($indicator->id, 3, '0', STR_PAD_LEFT),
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
    }
}
