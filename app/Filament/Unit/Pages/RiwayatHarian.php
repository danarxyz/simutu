<?php

namespace App\Filament\Unit\Pages;

use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class RiwayatHarian extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-table-cells';
    protected static ?string $navigationLabel = 'Riwayat Harian';
    protected static ?string $title = 'Riwayat Pengisian Harian';
    protected static ?string $slug = 'riwayat-harian';
    protected static \UnitEnum | string | null $navigationGroup = 'Pelaporan & Dokumen';
    protected static ?int $navigationSort = 15;
    protected string $view = 'filament.unit.pages.riwayat-harian';

    public ?int $selectedUnitId = null;
    public ?int $selectedMappingId = null;
    public int $selectedMonthNum;
    public int $selectedYear;
    public array $unitOptions = [];
    public array $mappingOptions = [];
    public array $rows = [];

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

        $this->mappingOptions = IndicatorUnitMapping::with('bookIndicator.indicator', 'bookIndicator.book')
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $this->selectedYear))
            ->get()
            ->map(fn ($m) => [
                'id'    => $m->id,
                'label' => $m->bookIndicator->indicator->judul_indikator,
            ])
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

        $mapping   = IndicatorUnitMapping::with('bookIndicator.indicator')->find($this->selectedMappingId);
        $indicator = $mapping?->bookIndicator?->indicator;
        $target    = $indicator?->target_pencapaian;
        $targetType = $indicator?->target_type;
        $targetFmt = $target !== null
            ? ($targetType === 'minimize' ? '≤' : '≥') . rtrim(rtrim(number_format($target, 2, '.', ''), '0'), '.') . '%'
            : null;

        $existing = DailyInput::with('enteredBy')
            ->where('mapping_id', $this->selectedMappingId)
            ->whereBetween('input_date', [$start, $end])
            ->get()
            ->keyBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

        $this->rows = [];
        $cursor = $start->copy();
        $until  = $end->lt(now()->startOfDay()) ? $end : now()->startOfDay();

        while ($cursor <= $until) {
            $key   = $cursor->format('Y-m-d');
            $input = $existing->get($key);

            if ($input) {
                $noPatient  = $input->numerator_value == 0 && $input->denominator_value == 0;
                $capaian    = $noPatient ? null : $input->result;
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
