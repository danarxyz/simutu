<?php

namespace App\Filament\Unit\Pages;

use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Components\Grid;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class RiwayatHarian extends Page implements HasForms
{
    use InteractsWithForms;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-table-cells';
    protected static ?string $navigationLabel = 'Riwayat Harian';
    protected static ?string $title = 'Riwayat Pengisian Harian';
    protected static ?string $slug = 'riwayat-harian';
    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Harian';
    protected static ?int $navigationSort = 15;
    protected string $view = 'filament.unit.pages.riwayat-harian';

    public ?int $selectedUnitId = null;
    public ?int $selectedMappingId = null;
    public int $selectedMonthNum;
    public int $selectedYear;
    public array $unitOptions = [];
    public array $mappingOptions = [];
    public array $rows = [];

    public function form($form)
    {
        $monthOptions = collect(range(1, 12))->mapWithKeys(fn ($m) => [
            $m => Carbon::createFromDate(null, $m, 1)->isoFormat('MMMM'),
        ])->toArray();

        $yearOptions = collect(range(now()->year, now()->year - 3))
            ->mapWithKeys(fn ($y) => [$y => (string) $y])
            ->toArray();

        return $form->schema([
            Grid::make(['default' => 1, 'md' => 2])->schema([
                Select::make('selectedUnitId')
                    ->label('Unit')
                    ->options(fn () => collect($this->unitOptions)->pluck('label', 'id')->toArray())
                    ->live()
                    ->visible(fn () => count($this->unitOptions) > 1)
                    ->columnSpanFull(),

                Select::make('selectedMappingId')
                    ->label('Indikator')
                    ->options(fn () => collect($this->mappingOptions)->pluck('label', 'id')->toArray())
                    ->live(),

                Grid::make(2)->schema([
                    Select::make('selectedMonthNum')
                        ->label('Bulan')
                        ->options($monthOptions)
                        ->live(),

                    Select::make('selectedYear')
                        ->label('Tahun')
                        ->options($yearOptions)
                        ->live(),
                ]),
            ]),
        ])->statePath('');
    }

    public function mount(): void
    {
        $this->selectedMonthNum = (int) now()->format('m');
        $this->selectedYear     = (int) now()->format('Y');

        $units = Auth::user()->units()->orderBy('units.name')->get(['units.id', 'units.name', 'units.code']);
        $this->unitOptions    = $units->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->code} — {$u->name}"])->toArray();
        $this->selectedUnitId = $units->first()?->id;

        $this->loadMappingOptions();
        $this->loadRows();
    }

    public function updatedSelectedUnitId(): void
    {
        $this->selectedMappingId = null;
        $this->loadMappingOptions();
        $this->loadRows();
    }

    private function loadMappingOptions(): void
    {
        if (! $this->selectedUnitId) {
            $this->mappingOptions = [];
            return;
        }

        $this->mappingOptions = IndicatorUnitMapping::join('book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id')
            ->join('indicators', 'indicators.id', '=', 'book_indicators.indicator_id')
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $this->selectedUnitId)
            ->where('books.year', $this->selectedYear)
            ->select(['indicator_unit_mappings.id', 'indicators.judul_indikator'])
            ->get()
            ->map(fn ($m) => ['id' => $m->id, 'label' => $m->judul_indikator])
            ->toArray();

        if (! $this->selectedMappingId && count($this->mappingOptions) > 0) {
            $this->selectedMappingId = $this->mappingOptions[0]['id'];
        }
    }

    public function updatedSelectedMonthNum(): void
    {
        $this->loadRows();
    }

    public function updatedSelectedYear(): void
    {
        $this->loadMappingOptions();
        $this->loadRows();
    }

    public function updatedSelectedMappingId(): void
    {
        $this->loadRows();
    }

    private function loadRows(): void
    {
        if (! $this->selectedMappingId) {
            $this->rows = [];
            return;
        }

        $start = Carbon::createFromDate($this->selectedYear, $this->selectedMonthNum, 1)->startOfMonth();
        $end   = $start->copy()->endOfMonth();

        $indicatorData = IndicatorUnitMapping::join('book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id')
            ->join('indicators', 'indicators.id', '=', 'book_indicators.indicator_id')
            ->where('indicator_unit_mappings.id', $this->selectedMappingId)
            ->select(['indicators.target_pencapaian', 'indicators.target_type'])
            ->first();
        $target     = $indicatorData?->target_pencapaian;
        $targetType = $indicatorData?->target_type;
        $targetFmt = $target !== null
            ? ($targetType === 'minimize' ? '≤' : '≥') . rtrim(rtrim(number_format($target, 2, '.', ''), '0'), '.') . '%'
            : null;

        $existing = DailyInput::select(['mapping_id', 'input_date', 'numerator_value', 'denominator_value', 'notes', 'entered_by'])
            ->with('enteredBy:id,name')
            ->where('mapping_id', $this->selectedMappingId)
            ->whereBetween('input_date', [$start, $end])
            ->get()
            ->keyBy(fn ($i) => substr($i->input_date, 0, 10));

        $this->rows = [];
        $cursor = $start->copy();
        $until  = $end->lt(now()->startOfDay()) ? $end : now()->startOfDay();

        while ($cursor <= $until) {
            $key   = $cursor->format('Y-m-d');
            $input = $existing->get($key);

            if ($input) {
                $noPatient  = $input->numerator_value == 0 && $input->denominator_value == 0;
                $dVal       = (float) $input->denominator_value;
                $capaian    = ($noPatient || $dVal == 0) ? null : round((float) $input->numerator_value / $dVal * 100, 2);
                $status     = null;
                if ($capaian !== null && $target !== null) {
                    $status = $targetType === 'minimize'
                        ? ($capaian <= (float) $target ? 'Tercapai' : 'Tidak Tercapai')
                        : ($capaian >= (float) $target ? 'Tercapai' : 'Tidak Tercapai');
                }

                $this->rows[] = [
                    'date'       => $cursor->isoFormat('D MMM'),
                    'n'          => $noPatient ? '—' : rtrim(rtrim(number_format($input->numerator_value, 2, '.', ''), '0'), '.'),
                    'd'          => $noPatient ? '—' : rtrim(rtrim(number_format($input->denominator_value, 2, '.', ''), '0'), '.'),
                    'capaian'    => $capaian !== null ? rtrim(rtrim(number_format($capaian, 2, '.', ''), '0'), '.') . '%' : ($noPatient ? 'Tdk Ada Pasien' : '—'),
                    'target'     => $targetFmt,
                    'status'     => $status,
                    'no_patient' => $noPatient,
                    'empty'      => false,
                    'notes'      => $input->notes ?? '',
                    'by'         => $input->enteredBy?->name ?? '—',
                ];
            } else {
                $this->rows[] = [
                    'date'       => $cursor->isoFormat('D MMM'),
                    'n'          => '—',
                    'd'          => '—',
                    'capaian'    => '—',
                    'target'     => $targetFmt,
                    'status'     => null,
                    'no_patient' => false,
                    'empty'      => true,
                    'notes'      => '',
                    'by'         => '—',
                ];
            }

            $cursor->addDay();
        }
    }
}
