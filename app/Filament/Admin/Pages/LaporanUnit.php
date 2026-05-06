<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use BackedEnum;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Concerns\InteractsWithForms;
use Livewire\Attributes\Url;
use App\Models\Unit;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Placeholder;
use App\Services\LaporanService;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;

class LaporanUnit extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-presentation-chart-bar';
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

    public ?array $data = [];
    public array $columns = [];
    public array $tableData = [];

    public function mount(): void
    {
        $unitId = $this->unitParam ? (int) $this->unitParam : null;
        $tahun  = null;
        $bulan  = null;

        if ($this->bulanParam && preg_match('/^(\d{4})-(\d{2})$/', $this->bulanParam, $m)) {
            $tahun = (int) $m[1];
            $bulan = (int) $m[2];
        }

        $this->form->fill([
            'unit_id'          => $unitId,
            'tampilan_periode' => $bulan ? 'bulanan' : null,
            'dinamis'          => $bulan,
            'tahun'            => $tahun ?? (int) date('Y'),
        ]);

        $this->updateColumns();

        if ($unitId && $bulan) {
            $this->submit(app(LaporanService::class));
        }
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

                        if (!($this->data['unit_id'] ?? null) || !($this->data['tampilan_periode'] ?? null)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Filter Belum Lengkap')
                                ->body('Pilih unit dan periode, lalu tampilkan laporan terlebih dahulu.')
                                ->warning()
                                ->send();
                            return;
                        }

                        ExportLaporanPdfJob::dispatch(
                            auth()->id(),
                            'unit',
                            $this->data,
                            'nasional',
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
                        if (!($this->data['unit_id'] ?? null) || !($this->data['tampilan_periode'] ?? null)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Filter Belum Lengkap')
                                ->body('Pilih unit dan periode, lalu tampilkan laporan terlebih dahulu.')
                                ->warning()
                                ->send();
                            return;
                        }

                        ExportLaporanExcelJob::dispatch(
                            auth()->id(),
                            'unit',
                            $this->data,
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
                Grid::make(5)
                    ->schema([
                        Select::make('unit_id')
                            ->label('Unit Kerja')
                            ->placeholder('PILIH UNIT')
                            ->extraAttributes(['class' => 'fi-select-input'])
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => 
                                Unit::query()
                                    ->where('name', 'ilike', "%{$search}%")
                                    ->orWhere('code', 'ilike', "%{$search}%")
                                    ->limit(50)
                                    ->pluck('name', 'id')
                                    ->toArray()
                            )
                            ->options(Unit::query()->limit(50)->pluck('name', 'id'))
                            ->getOptionLabelUsing(fn ($value): ?string => Unit::find($value)?->name)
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

                        // Baris ke-4: Tombol Tampilkan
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

        $unitId      = $this->data['unit_id'] ?? null;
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

        $this->dispatch('laporan-loaded');
    }
}
