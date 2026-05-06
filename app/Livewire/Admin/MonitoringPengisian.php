<?php

namespace App\Livewire\Admin;

use App\Enums\WaEventType;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

class MonitoringPengisian extends Component
{
    #[Url(as: 'level', except: 1)]
    public int $level = 1;

    #[Url(as: 'unit', except: '')]
    public ?int $selectedUnitId = null;

    #[Url(as: 'date', except: '')]
    public ?string $selectedDate = null;

    #[Url(as: 'mapping', except: '')]
    public ?int $selectedMappingId = null;

    #[Url(as: 'bulan', except: '')]
    public string $currentMonth = '';

    public function mount(): void
    {
        if (! $this->currentMonth) {
            $this->currentMonth = now()->format('Y-m');
        }
    }

    #[Computed]
    public function graceDays(): int
    {
        return (int) \Illuminate\Support\Facades\Cache::remember(
            'setting:grace_period_days',
            now()->addHour(),
            fn () => \App\Models\Setting::where('key', 'grace_period_days')->value('value') ?: 5
        );
    }

    #[Computed]
    public function gracePeriodStats(): array
    {
        $today     = today();
        $graceDays = $this->graceDays;

        // Only active when: viewing current month AND today is within grace period (days 1–graceDays)
        if ($this->currentMonth !== $today->format('Y-m') || $today->day > $graceDays) {
            return [];
        }

        $daysLeft  = $graceDays - $today->day;
        $prevMonth = $today->copy()->subMonth();
        $prevYear  = $prevMonth->year;
        $prevMonthNum = $prevMonth->month;
        $totalDays = $prevMonth->daysInMonth;

        $start = Carbon::create($prevYear, $prevMonthNum, 1)->startOfMonth();
        $end   = Carbon::create($prevYear, $prevMonthNum, 1)->addMonth()->startOfMonth();

        $units = Unit::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);

        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereIn('unit_id', $units->pluck('id'))
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $prevYear))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');

        $inputsByUnitDate = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $allMappingIds)
            ->where('input_date', '>=', $start)
            ->where('input_date', '<', $end)
            ->select(['mapping_id', 'input_date'])
            ->get()
            ->groupBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

        $unitStats = $units->map(function (Unit $unit) use ($mappingsByUnit, $inputsByUnitDate, $totalDays) {
            $unitMappingIds = $mappingsByUnit->get($unit->id, collect())->pluck('id');
            $total = $unitMappingIds->count();

            if ($total === 0) {
                return null;
            }

            $filledDays = 0;
            foreach ($inputsByUnitDate as $dateInputs) {
                $dayInputs = $dateInputs->whereIn('mapping_id', $unitMappingIds);
                $count = $dayInputs->unique('mapping_id')->count();
                $allRealData = $count >= $total
                    && $dayInputs->every(fn ($i) => $i->denominator_value > 0);
                if ($allRealData) {
                    $filledDays++;
                }
            }

            return [
                'unit_code'   => $unit->code,
                'unit_name'   => $unit->name,
                'filled_days' => $filledDays,
                'total_days'  => $totalDays,
                'pct'         => $totalDays > 0 ? (int) round($filledDays / $totalDays * 100) : 0,
            ];
        })->filter()->values()->sortBy('pct')->values()->all();

        return [
            'daysLeft'  => $daysLeft,
            'prevMonth' => $prevMonth->translatedFormat('F Y'),
            'units'     => $unitStats,
        ];
    }

    #[Computed]
    public function gracePeriodDaysLeft(): ?int
    {
        $today     = today();
        $graceDays = $this->graceDays;
        $daysLeft  = $graceDays - $today->day;
        return ($daysLeft >= 0 && $today->day <= $graceDays) ? $daysLeft : null;
    }

    #[Computed]
    public function isMonthLocked(): bool
    {
        $deadline = Carbon::parse($this->currentMonth . '-01')->endOfMonth()->addDays($this->graceDays);
        return today()->gt($deadline);
    }

    // ─── Level 1 ──────────────────────────────────────────────────────────────

    #[Computed]
    public function unitStats(): \Illuminate\Support\Collection
    {
        [$year, $month] = explode('-', $this->currentMonth);
        $today = today();

        $currentMonthDate = Carbon::createFromDate($year, $month, 1);
        $isCurrentMonth   = $currentMonthDate->isSameMonth($today);
        $daysElapsed = $isCurrentMonth ? $today->day : $currentMonthDate->daysInMonth;

        $units   = Unit::where('is_active', true)->with('picUser')->orderBy('name')->get();
        $unitIds = $units->pluck('id');

        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereIn('unit_id', $unitIds)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end   = Carbon::create($year, $month, 1)->addMonth()->startOfMonth();

        $inputsByMapping = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $allMappingIds)
            ->where('input_date', '>=', $start)
            ->where('input_date', '<', $end)
            ->select(['mapping_id', 'input_date', 'denominator_value'])
            ->get()
            ->groupBy('mapping_id');

        return $units->map(function (Unit $unit) use ($mappingsByUnit, $inputsByMapping, $daysElapsed, $today) {
            $unitMappingIds = $mappingsByUnit->get($unit->id, collect())->pluck('id');
            $totalMappings  = $unitMappingIds->count();

            if ($unitMappingIds->isEmpty()) {
                return [
                    'unit'           => $unit,
                    'status'         => 'no_indicator',
                    'days_filled'    => 0,
                    'days_elapsed'   => $daysElapsed,
                    'total_mappings' => 0,
                    'last_input'     => null,
                    'pic'            => $unit->picUser,
                ];
            }

            // dateToInputs: date → collection of {mapping_id, denominator_value}
            $dateToInputs = collect();
            foreach ($unitMappingIds as $mappingId) {
                foreach ($inputsByMapping->get($mappingId, collect()) as $input) {
                    $dateStr = Carbon::parse($input->input_date)->format('Y-m-d');
                    if (! $dateToInputs->has($dateStr)) {
                        $dateToInputs->put($dateStr, collect());
                    }
                    $dateToInputs->get($dateStr)->push((object)['mapping_id' => $mappingId, 'denominator_value' => $input->denominator_value]);
                }
            }

            $daysFilled    = 0;
            $lastInputDate = null;

            foreach ($dateToInputs as $date => $inputs) {
                $d = Carbon::parse($date);
                $allFilled = $inputs->unique('mapping_id')->count() >= $totalMappings;
                if ($d->lte($today) && $allFilled) {
                    $daysFilled++;
                    if ($lastInputDate === null || $d->gt(Carbon::parse($lastInputDate))) {
                        $lastInputDate = $date;
                    }
                }
            }

            $status = match (true) {
                $daysFilled === 0          => 'belum',
                $daysFilled < $daysElapsed => 'sebagian',
                default                    => 'lengkap',
            };

            return [
                'unit'           => $unit,
                'status'         => $status,
                'days_filled'    => $daysFilled,
                'days_elapsed'   => $daysElapsed,
                'total_mappings' => $totalMappings,
                'last_input'     => $lastInputDate,
                'pic'            => $unit->picUser,
            ];
        });
    }

    public function selectUnit(int $unitId): void
    {
        $this->selectedUnitId   = $unitId;
        $this->selectedDate     = null;
        $this->selectedMappingId = null;
        $this->level            = 2;
        unset($this->unitStats);
    }

    // ─── Level 2 — Calendar ───────────────────────────────────────────────────

    #[Computed]
    public function calendarDays(): array
    {
        if (! $this->selectedUnitId) return [];

        [$year, $month] = explode('-', $this->currentMonth);
        $date  = Carbon::createFromDate($year, $month, 1);
        $today = today();

        $mappingIds    = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->pluck('id');
        $totalMappings = $mappingIds->count();

        $inputsByDate = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingIds)
            ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
            ->where('input_date', '<', Carbon::create($year, $month, 1)->addMonth()->startOfMonth())
            ->get()
            ->groupBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

        $days        = [];
        $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY);
        $endOfWeek   = $date->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $current     = $startOfWeek->copy();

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
                    $filledCount === 0            => 'empty',
                    $filledCount < $totalMappings => 'partial',
                    default                       => 'full',
                };
            }

            $dotColor = match ($status) {
                'full'    => $isToday ? 'bg-white' : 'bg-emerald-500',
                'partial' => $isToday ? 'bg-amber-200' : 'bg-amber-400',
                'empty'   => ($isCurrentMonth && ! $isFuture) ? ($isToday ? 'bg-gray-100' : 'bg-gray-300') : false,
                default   => false,
            };

            $base      = 'flex flex-col items-center justify-center text-sm rounded-lg h-14 transition ';
            $cellClass = match (true) {
                ! $isCurrentMonth => $base . 'text-gray-200 cursor-default',
                $isFuture         => $base . 'text-gray-300 cursor-default',
                $isToday          => $base . 'bg-primary-500 text-white font-bold shadow hover:bg-primary-600',
                default           => $base . 'hover:bg-gray-100 text-gray-700 font-medium cursor-pointer',
            };

            $days[] = [
                'date'             => $dateString,
                'day'              => $current->day,
                'is_current_month' => $isCurrentMonth,
                'is_today'         => $isToday,
                'status'           => $status,
                'disabled'         => ! $isCurrentMonth || $isFuture,
                'cellClass'        => $cellClass,
                'dotColor'         => $dotColor,
            ];

            $current->addDay();
        }

        return $days;
    }

    #[Computed]
    public function calendarMonthLabel(): string
    {
        return Carbon::parse($this->currentMonth . '-01')->isoFormat('MMMM YYYY');
    }

    #[Computed]
    public function selectedUnitName(): string
    {
        return $this->unitStats
            ->firstWhere(fn ($s) => $s['unit']->id === $this->selectedUnitId)['unit']->name ?? '';
    }

    public function prevMonth(): void
    {
        $this->currentMonth     = Carbon::parse($this->currentMonth . '-01')->subMonth()->format('Y-m');
        $this->selectedDate     = null;
        $this->editModeUnlocked = false;
        unset($this->calendarDays);
    }

    public function nextMonth(): void
    {
        $next = Carbon::parse($this->currentMonth . '-01')->addMonth();
        if ($next->isFuture()) return;
        $this->currentMonth     = $next->format('Y-m');
        $this->selectedDate     = null;
        $this->editModeUnlocked = false;
        unset($this->calendarDays);
    }

    public function selectDate(string $date): void
    {
        $this->selectedDate      = $date;
        $this->selectedMappingId = null;
        $this->level             = 3;
        unset($this->indicatorList);
    }

    // ─── Level 3 — Indicator List ─────────────────────────────────────────────

    #[Computed]
    public function indicatorList(): array
    {
        if (! $this->selectedUnitId || ! $this->selectedDate) return [];

        [$year, $month] = explode('-', $this->currentMonth);
        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with(['bookIndicator.indicator'])
            ->get();

        $mappingIds = $mappings->pluck('id');
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd   = Carbon::create($year, $month, 1)->addMonth()->startOfMonth();

        // Per-day status for the selected date
        $dayInputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingIds)
            ->where('input_date', $this->selectedDate)
            ->get()
            ->keyBy('mapping_id');

        // Cumulative totals for the whole month (SUM N / SUM D where D > 0)
        $monthTotals = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingIds)
            ->where('input_date', '>=', $monthStart)
            ->where('input_date', '<', $monthEnd)
            ->where('denominator_value', '>', 0)
            ->selectRaw('mapping_id, SUM(numerator_value) as total_n, SUM(denominator_value) as total_d')
            ->groupBy('mapping_id')
            ->get()
            ->keyBy('mapping_id');

        $list = [];
        foreach ($mappings as $mapping) {
            $indicator  = $mapping->bookIndicator->indicator;
            $dayInput   = $dayInputs->get($mapping->id);
            $monthTotal = $monthTotals->get($mapping->id);

            $snapshot   = $mapping->bookIndicator->snapshot_data ?? [];
            $target     = isset($snapshot['target_pencapaian'])
                ? (float) $snapshot['target_pencapaian']
                : ($indicator->target_pencapaian !== null ? (float) $indicator->target_pencapaian : null);
            $targetType = $snapshot['target_type'] ?? $indicator->target_type ?? 'maximize';

            $totalN = $monthTotal?->total_n;
            $totalD = $monthTotal?->total_d;
            $capaian = ($totalD && $totalD > 0) ? round($totalN / $totalD * 100, 2) : null;

            $status = null;
            if ($capaian !== null && $target !== null) {
                $status = $targetType === 'minimize'
                    ? ($capaian <= $target ? 'Tercapai' : 'Tidak Tercapai')
                    : ($capaian >= $target ? 'Tercapai' : 'Tidak Tercapai');
            }

            // Day status: filled = has record, no_patient = N=0 D=0, empty = no record
            $dayStatus = match(true) {
                $dayInput === null                                                      => 'empty',
                $dayInput->numerator_value == 0 && $dayInput->denominator_value == 0  => 'no_patient',
                default                                                                => 'filled',
            };

            $list[] = [
                'mapping_id'  => $mapping->id,
                'judul'       => $indicator->judul_indikator,
                'total_n'     => $totalN,
                'total_d'     => $totalD,
                'capaian'     => $capaian,
                'target'      => $target,
                'target_type' => $targetType,
                'status'      => $status,
                'day_status'  => $dayStatus,
            ];
        }

        return $list;
    }

    public function selectMapping(int $mappingId): void
    {
        $this->selectedMappingId = $mappingId;
        $this->level             = 4;
        unset($this->indicatorDetail);
    }

    // ─── Level 4 — Indicator Detail ───────────────────────────────────────────

    #[Computed]
    public function indicatorDetail(): array
    {
        if (! $this->selectedMappingId) return [];

        $mapping   = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with(['bookIndicator.indicator', 'unit.picUser'])
            ->find($this->selectedMappingId);

        if (! $mapping) return [];

        $indicator  = $mapping->bookIndicator->indicator;
        $snapshot   = $mapping->bookIndicator->snapshot_data ?? [];
        $target     = isset($snapshot['target_pencapaian'])
            ? (float) $snapshot['target_pencapaian']
            : ($indicator->target_pencapaian !== null ? (float) $indicator->target_pencapaian : null);
        $targetType = $snapshot['target_type'] ?? $indicator->target_type ?? 'maximize';

        [$year, $month] = explode('-', $this->currentMonth);

        $inputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->where('mapping_id', $this->selectedMappingId)
            ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
            ->where('input_date', '<', Carbon::create($year, $month, 1)->addMonth()->startOfMonth())
            ->orderBy('input_date')
            ->get()
            ->keyBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

        $daysInMonth = Carbon::createFromDate($year, $month, 1)->daysInMonth;
        $today       = today();
        $dailyRows   = [];
        $totalN = 0;
        $totalD = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date   = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $carbon = Carbon::parse($date);
            $input  = $inputs->get($date);
            $isFuture = $carbon->gt($today);

            $n = $input?->numerator_value;
            $d = $input?->denominator_value;
            $capaian = ($d !== null && $d > 0) ? round($n / $d * 100, 2) : null;

            if ($d !== null && $d > 0) {
                $totalN += $n;
                $totalD += $d;
            }

            $dailyRows[] = [
                'date'         => $date,
                'day'          => $day,
                'n'            => $n,
                'd'            => $d,
                'capaian'      => $capaian,
                'filled'       => $input !== null,
                'future'       => $isFuture,
                'admin_edited' => $input && (
                    $input->notes === '__admin_edit__' ||
                    str_starts_with($input->notes ?? '', '__admin:')
                ),
            ];
        }

        $akumulasi = $totalD > 0 ? round($totalN / $totalD * 100, 2) : null;
        $akumulasiStatus = null;
        if ($akumulasi !== null && $target !== null) {
            $akumulasiStatus = $targetType === 'minimize'
                ? ($akumulasi <= $target ? 'Tercapai' : 'Tidak Tercapai')
                : ($akumulasi >= $target ? 'Tercapai' : 'Tidak Tercapai');
        }

        return [
            'indicator'        => $indicator,
            'snapshot'         => $snapshot,
            'target'           => $target,
            'target_type'      => $targetType,
            'daily_rows'       => $dailyRows,
            'akumulasi'        => $akumulasi,
            'akumulasi_status' => $akumulasiStatus,
            'unit'             => $mapping->unit,
            'pic'              => $mapping->unit->picUser,
        ];
    }

    // ─── Admin Edit ──────────────────────────────────────────────────────────

    public bool    $editModeUnlocked = false;
    public string  $unlockPassword   = '';
    public bool    $showUnlockModal  = false;

    public ?string $editingDate     = null;
    public ?float  $editN           = null;
    public ?float  $editD           = null;
    public ?float  $editOriginalN   = null;
    public ?float  $editOriginalD   = null;
    public string  $editReason      = '';
    public bool    $showEditModal   = false;

    public function openUnlock(): void
    {
        $this->unlockPassword = '';
        $this->showUnlockModal = true;
    }

    public function submitUnlock(): void
    {
        $this->validate(['unlockPassword' => ['required']], [
            'unlockPassword.required' => 'Password wajib diisi.',
        ]);

        if (! Auth::validate(['email' => Auth::user()->email, 'password' => $this->unlockPassword])) {
            $this->addError('unlockPassword', 'Password salah.');
            return;
        }

        $this->editModeUnlocked = true;
        $this->showUnlockModal  = false;
        $this->unlockPassword   = '';
    }

    public function lockEditMode(): void
    {
        $this->editModeUnlocked = false;
    }

    public function openEdit(string $date): void
    {
        $existing = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->where('mapping_id', $this->selectedMappingId)
            ->where('input_date', $date)
            ->first();

        $this->editingDate   = $date;
        $this->editN         = $existing?->numerator_value;
        $this->editD         = $existing?->denominator_value;
        $this->editOriginalN = $existing?->numerator_value;
        $this->editOriginalD = $existing?->denominator_value;
        $this->editReason    = '';
        $this->showEditModal = true;
    }

    public function saveEdit(): void
    {
        if (! auth()->user()?->hasRole('admin')) {
            $this->addError('editGeneral', 'Tidak diizinkan.');
            return;
        }

        $rules = [
            'editN' => ['required', 'numeric', 'min:0'],
            'editD' => ['required', 'numeric', 'min:0'],
        ];

        if ($this->isMonthLocked) {
            $rules['editReason'] = ['required', 'string', 'min:10'];
        }

        $this->validate($rules, [
            'editReason.required' => 'Alasan wajib diisi untuk periode terkunci.',
            'editReason.min'      => 'Alasan minimal 10 karakter.',
        ]);

        $nUnchanged = $this->editOriginalN === null
            ? $this->editN === null
            : (float) $this->editN === (float) $this->editOriginalN;
        $dUnchanged = $this->editOriginalD === null
            ? $this->editD === null
            : (float) $this->editD === (float) $this->editOriginalD;

        if ($nUnchanged && $dUnchanged) {
            $this->addError('editGeneral', 'Tidak ada perubahan data.');
            return;
        }

        if ($this->editN > $this->editD && $this->editD > 0) {
            $this->addError('editN', 'Numerator tidak boleh lebih besar dari denominator.');
            return;
        }

        $notes = $this->isMonthLocked ? '__admin:' . $this->editReason : '__admin_edit__';

        DailyInput::updateOrCreate(
            ['mapping_id' => $this->selectedMappingId, 'input_date' => $this->editingDate],
            ['numerator_value' => $this->editN, 'denominator_value' => $this->editD, 'entered_by' => Auth::id(), 'notes' => $notes]
        );

        $mapping = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with('unit.picUser')
            ->find($this->selectedMappingId);

        if ($mapping?->unit) {
            app(WaNotificationService::class)->dispatchForUnit(
                WaEventType::AdminDataEdited,
                $mapping->unit,
                [
                    'unit_name' => $mapping->unit->name,
                    'pic_name'  => $mapping->unit->picUser?->name ?? '-',
                    'date'      => Carbon::parse($this->editingDate)->translatedFormat('d F Y'),
                    'old_n'     => $this->editOriginalN ?? '—',
                    'old_d'     => $this->editOriginalD ?? '—',
                    'new_n'     => $this->editN,
                    'new_d'     => $this->editD,
                    'reason'    => $this->editReason ?: 'Koreksi data oleh admin',
                ]
            );
        }

        $this->showEditModal = false;
        $this->editingDate   = null;
        $this->editReason    = '';
        unset($this->indicatorDetail);
    }

    public function closeEdit(): void
    {
        $this->showEditModal = false;
        $this->editingDate   = null;
        $this->editN         = null;
        $this->editD         = null;
        $this->editReason    = '';
    }

    // ─── Navigation helpers ───────────────────────────────────────────────────

    public function backToLevel(int $level): void
    {
        $this->level            = $level;
        $this->editModeUnlocked = false;
        if ($level <= 1) {
            $this->selectedUnitId    = null;
            $this->selectedDate      = null;
            $this->selectedMappingId = null;
            unset($this->unitStats);
        }
        if ($level <= 2) {
            $this->selectedDate      = null;
            $this->selectedMappingId = null;
            unset($this->calendarDays);
        }
        if ($level <= 3) {
            $this->selectedMappingId = null;
            unset($this->indicatorList);
        }
    }

    public function render()
    {
        return view('livewire.admin.monitoring-pengisian');
    }
}
