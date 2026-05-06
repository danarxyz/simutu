<?php

namespace App\Filament\Unit\Pages;

use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\RevisionRequest;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class InputHarian extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-pencil-square';
    protected static ?string $navigationLabel = 'Input Harian';
    protected static ?string $title = 'Input Harian Mutu';
    protected static ?string $slug = 'input-harian';
    protected static ?int $navigationSort = 10;
    protected string $view = 'filament.unit.pages.input-harian';

    public ?int $selectedUnitId = null;
    public ?string $currentMonth = null;
    public ?string $selectedDate = null;
    public ?int $selectedMappingId = null;
    public array $userUnits = [];
    public array $calendarDays = [];
    public array $inputs = [];
    public string $monthLabel = '';
    public bool $currentPeriodOpen = false;
    public ?string $currentPeriodLockedAt = null;
    public ?int $currentPeriodId = null;
    public ?int $currentPeriodPendingRequestId = null;
    public array $deadlineHints = [];
    public bool $showConfirmModal = false;
    public ?int $pendingMappingId = null;

    public function mount(): void
    {
        $units = Auth::user()->units()->orderBy('units.name')->get(['units.id', 'units.name', 'units.code']);
        $this->userUnits = $units->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->code} — {$u->name}"])->toArray();
        $this->selectedUnitId = $units->first()?->id;

        $requestedMonth = request()->query('month');
        $this->currentMonth = ($requestedMonth && preg_match('/^\d{4}-\d{2}$/', $requestedMonth))
            ? $requestedMonth
            : now()->format('Y-m');

        $this->refreshCalendar();
    }

    public function switchUnit($unitId): void
    {
        if (! Auth::user()->units->pluck('id')->contains($unitId)) {
            return;
        }
        $this->selectedUnitId = $unitId;
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
        $this->refreshCalendar();
    }

    public function refreshCalendar(): void
    {
        $this->monthLabel = Carbon::parse($this->currentMonth . '-01')->isoFormat('MMMM YYYY');
        $this->calendarDays = $this->buildCalendarDays();
        $this->refreshPeriodStatus();
        $this->refreshDeadlineHints();
    }

    private function refreshCalendarDot(): void
    {
        if ($this->selectedDate === null) {
            return;
        }

        $filledCount = collect($this->inputs)->filter(
            fn ($inp) => ($inp['no_patient'] ?? false) || ($inp['n'] !== '' && $inp['d'] !== '')
        )->count();
        $totalMappings = count($this->inputs);

        $status = match (true) {
            $filledCount === 0            => 'empty',
            $filledCount < $totalMappings => 'partial',
            default                       => 'full',
        };

        foreach ($this->calendarDays as $i => $day) {
            if ($day['date'] !== $this->selectedDate) {
                continue;
            }
            $isToday  = $day['is_today'];
            $dotColor = match ($status) {
                'full'    => $isToday ? 'bg-white' : 'bg-emerald-500',
                'partial' => $isToday ? 'bg-amber-200' : 'bg-amber-400',
                default   => $isToday ? 'bg-gray-100' : 'bg-gray-300',
            };
            $this->calendarDays[$i]['status']   = $status;
            $this->calendarDays[$i]['dotColor'] = $dotColor;
            break;
        }
    }

    private function refreshPeriodStatus(): void
    {
        [$year, $month] = explode('-', $this->currentMonth);
        $period = SubmissionPeriod::where('unit_id', $this->selectedUnitId)
            ->where('period_month', (int) $month)
            ->where('period_year', (int) $year)
            ->first();
        $this->currentPeriodOpen     = $period?->is_open ?? false;
        $this->currentPeriodId       = $period?->id;
        $this->currentPeriodPendingRequestId = $period
            ? RevisionRequest::where('submission_period_id', $period->id)
                ->where('status', 'pending')
                ->value('id')
            : null;
        $this->currentPeriodLockedAt = $period?->locked_at
            ? Carbon::parse($period->locked_at)->translatedFormat('d M Y, H:i')
            : null;
    }

    private function refreshDeadlineHints(): void
    {
        $today         = today();
        $graceDays     = (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;
        $deadline      = $today->copy()->startOfMonth()->addDays($graceDays - 1);
        $daysRemaining = $today->diffInDays($deadline, false);

        if ($daysRemaining < 0 || $daysRemaining >= $graceDays) {
            $this->deadlineHints = [];
            return;
        }

        $prevMonth    = $today->copy()->subMonth();
        $prevYear     = $prevMonth->year;
        $prevMonthNum = $prevMonth->month;
        $totalDays    = $prevMonth->daysInMonth;

        $mappingIds    = IndicatorUnitMapping::where('unit_id', $this->selectedUnitId)->pluck('id');
        $totalMappings = $mappingIds->count();
        $filledDays    = 0;

        if ($totalMappings > 0) {
            $inputsByDate = DailyInput::whereIn('mapping_id', $mappingIds)
                ->whereYear('input_date', $prevYear)
                ->whereMonth('input_date', $prevMonthNum)
                ->get()
                ->groupBy(fn ($i) => \Carbon\Carbon::parse($i->input_date)->format('Y-m-d'));

            foreach ($inputsByDate as $dateInputs) {
                if ($dateInputs->unique('mapping_id')->count() >= $totalMappings) {
                    $filledDays++;
                }
            }
        }

        $this->deadlineHints = [[
            'type'          => 'grace',
            'prevMonthName' => $prevMonth->translatedFormat('F Y'),
            'label'         => $daysRemaining === 0 ? 'HARI INI TERAKHIR!' : "Sisa {$daysRemaining} hari",
            'filledDays'    => $filledDays,
            'totalDays'     => $totalDays,
            'urgent'        => $daysRemaining <= 1,
        ]];
    }

    public function buildCalendarDays(): array
    {
        [$year, $month] = explode('-', $this->currentMonth);
        $date = Carbon::createFromDate($year, $month, 1);
        $today = today();

        $mappingIds = IndicatorUnitMapping::where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->pluck('id');
        $totalMappings = $mappingIds->count();

        $inputsByDate = DailyInput::whereIn('mapping_id', $mappingIds)
            ->whereYear('input_date', $year)
            ->whereMonth('input_date', $month)
            ->get()
            ->groupBy(fn ($input) => Carbon::parse($input->input_date)->format('Y-m-d'));

        $days = [];
        $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY);
        $endOfWeek   = $date->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $current = $startOfWeek->copy();

        while ($current <= $endOfWeek) {
            $isCurrentMonth = $current->month == (int) $month;
            $isToday        = $current->isToday();
            $isFuture       = $current->gt($today);
            $dateString     = $current->format('Y-m-d');

            $status = 'empty';
            if ($isCurrentMonth && ! $isFuture) {
                $filledCount = $inputsByDate->get($dateString, collect())
                    ->pluck('mapping_id')->unique()->count();

                $status = match (true) {
                    $filledCount === 0              => 'empty',
                    $filledCount < $totalMappings   => 'partial',
                    default                         => 'full',
                };
            }

            $disabled = ! $isCurrentMonth || $isFuture;

            $dotColor = match ($status) {
                'full'    => $isToday ? 'bg-white' : 'bg-emerald-500',
                'partial' => $isToday ? 'bg-amber-200' : 'bg-amber-400',
                'empty'   => ($isCurrentMonth && ! $isFuture) ? ($isToday ? 'bg-gray-100' : 'bg-gray-300') : false,
                default   => false,
            };

            $base = 'flex flex-col items-center justify-center text-sm rounded-lg h-10 transition ';
            $cellClass = match (true) {
                ! $isCurrentMonth => $base . 'text-gray-200 cursor-default',
                $isFuture         => $base . 'text-gray-300 cursor-default',
                $isToday          => $base . 'bg-primary-500 text-white font-bold shadow hover:bg-primary-600',
                default           => $base . 'hover:bg-gray-100 text-gray-700 font-medium',
            };

            $days[] = [
                'date'             => $dateString,
                'day'              => $current->day,
                'is_current_month' => $isCurrentMonth,
                'is_today'         => $isToday,
                'status'           => $status,
                'disabled'         => $disabled,
                'cellClass'        => $cellClass,
                'dotColor'         => $dotColor,
            ];
            $current->addDay();
        }

        return $days;
    }

    public function selectDate(string $date): void
    {
        $this->selectedDate = $date;
        $this->selectedMappingId = null;
        $this->loadInputs();
    }

    public function backToCalendar(): void
    {
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
    }

    public function backToIndicators(): void
    {
        $this->selectedMappingId = null;
    }

    public function selectMapping(int $mappingId): void
    {
        $this->selectedMappingId = $mappingId;
    }

    private function loadInputs(): void
    {
        $year = Carbon::parse($this->selectedDate)->year;

        $mappings = IndicatorUnitMapping::with(['bookIndicator.indicator', 'unit'])
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->get();

        $existingInputs = DailyInput::whereIn('mapping_id', $mappings->pluck('id'))
            ->where('input_date', $this->selectedDate)
            ->get()
            ->keyBy('mapping_id');

        $this->inputs = [];
        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $unit      = $mapping->unit;
            $existing  = $existingInputs->get($mapping->id);

            $n = $existing !== null ? (string) $existing->numerator_value : '';
            $d = $existing !== null ? (string) $existing->denominator_value : '';

            $noPatient = $existing !== null
                && $existing->numerator_value == 0
                && $existing->denominator_value == 0;

            $capaian = ($d !== '' && (float) $d > 0)
                ? round((float) $n / (float) $d * 100, 2)
                : null;

            $status = $this->computeStatus($capaian, $indicator->target_pencapaian, $indicator->target_type);

            $this->inputs[$mapping->id] = [
                'judul'       => $indicator->judul_indikator,
                'unit'        => $unit->code,
                'target'      => $indicator->target_pencapaian,
                'target_type' => $indicator->target_type,
                'n'           => $n,
                'd'           => $d,
                'no_patient'  => $noPatient,
                'notes'       => $existing?->notes ?? '',
                'capaian'     => $capaian,
                'status'      => $status,
                'error'       => '',
            ];
        }
    }

    public function toggleNoPatient(int $mappingId): void
    {
        $this->inputs[$mappingId]['no_patient'] = ! ($this->inputs[$mappingId]['no_patient'] ?? false);
        $this->inputs[$mappingId]['error']      = '';
    }

    public function requestConfirm(int $mappingId): void
    {
        if (! $this->currentPeriodOpen) {
            Notification::make()->title('Periode terkunci')->danger()->send();
            return;
        }

        $data      = $this->inputs[$mappingId] ?? null;
        $noPatient = (bool) ($data['no_patient'] ?? false);

        $this->inputs[$mappingId]['error'] = '';

        if (! $noPatient) {
            $n = $data['n'] ?? '';
            $d = $data['d'] ?? '';

            if ($n === '' || $d === '') {
                $this->inputs[$mappingId]['error'] = 'Isi Numerator dan Denominator terlebih dahulu.';
                return;
            }

            if ((float) $n > 0 && (float) $d == 0) {
                $this->inputs[$mappingId]['error'] = 'Denominator tidak boleh 0 jika Numerator diisi.';
                return;
            }

            if ((float) $d > 0 && (float) $n > (float) $d) {
                $this->inputs[$mappingId]['error'] = 'Numerator tidak boleh melebihi Denominator.';
                return;
            }
        }

        $this->pendingMappingId = $mappingId;
        $this->showConfirmModal = true;
    }

    public function saveOne(): void
    {
        $mappingId = $this->pendingMappingId;
        $this->showConfirmModal = false;
        $this->pendingMappingId = null;

        if (! $this->currentPeriodOpen || $mappingId === null) {
            return;
        }

        $data = $this->inputs[$mappingId] ?? null;
        if ($data === null) {
            return;
        }

        $noPatient = (bool) ($data['no_patient'] ?? false);

        if ($noPatient) {
            $n = '0';
            $d = '0';
        } else {
            $n = $data['n'];
            $d = $data['d'];
        }

        DailyInput::updateOrCreate(
            ['mapping_id' => $mappingId, 'input_date' => $this->selectedDate],
            [
                'numerator_value'   => (float) $n,
                'denominator_value' => (float) $d,
                'notes'             => $data['notes'],
                'entered_by'        => Auth::id(),
            ]
        );

        $dVal    = (float) $d;
        $capaian = $dVal > 0 ? round((float) $n / $dVal * 100, 2) : null;
        $status  = $this->computeStatus($capaian, $this->inputs[$mappingId]['target'], $this->inputs[$mappingId]['target_type']);

        $this->inputs[$mappingId]['capaian']    = $capaian;
        $this->inputs[$mappingId]['status']     = $status;
        $this->inputs[$mappingId]['no_patient'] = $noPatient;
        $this->refreshCalendarDot();

        $this->selectedMappingId = null;
    }

    private function computeStatus(?float $capaian, mixed $target, ?string $targetType): ?string
    {
        if ($capaian === null || $target === null) {
            return null;
        }
        return ($targetType === 'minimize')
            ? ($capaian <= (float) $target ? 'Tercapai' : 'Tidak Tercapai')
            : ($capaian >= (float) $target ? 'Tercapai' : 'Tidak Tercapai');
    }

    public function prevMonth(): void
    {
        $this->changeMonth(-1);
    }

    public function nextMonth(): void
    {
        $this->changeMonth(1);
    }

    public function goToPrevMonth(): void
    {
        $this->changeMonth(-1);
    }

    private function changeMonth(int $delta): void
    {
        $newMonth = Carbon::parse($this->currentMonth . '-01')->addMonths($delta);
        if ($newMonth->isFuture()) {
            return;
        }
        $this->currentMonth = $newMonth->format('Y-m');
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
        $this->refreshCalendar();
    }
}
