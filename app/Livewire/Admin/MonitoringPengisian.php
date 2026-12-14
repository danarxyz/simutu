<?php

namespace App\Livewire\Admin;

use App\Enums\SettingKey;
use App\Enums\TargetType;
use App\Enums\WaEventType;
use App\Filament\Concerns\AdminOnlyWidget;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\WaTemplate;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

class MonitoringPengisian extends Component
{
    // Halaman induk hanya untuk admin, tetapi komponen ini dilayani sendiri
    // (kirim pengingat WA, ubah data) sehingga role diperiksa di tiap permintaan.
    use AdminOnlyWidget;

    #[Url(as: 'level', except: 1, history: true)]
    public int $level = 1;

    #[Url(as: 'unit', except: '')]
    public ?int $selectedUnitId = null;

    #[Url(as: 'date', except: '')]
    public ?string $selectedDate = null;

    #[Url(as: 'mapping', except: '')]
    public ?int $selectedMappingId = null;

    #[Url(as: 'bulan', except: '')]
    public string $currentMonth = '';

    /** Filter status di tabel unit (level 1). Hanya mengubah tampilan, bukan data. */
    #[Url(as: 'status', except: 'semua')]
    public string $statusFilter = 'semua';

    public const STATUS_FILTERS = ['semua', 'belum', 'sebagian', 'lengkap'];

    /** Rentang tampilan tabel level 1: 'bulan' (default) atau 'hari' (hanya untuk bulan berjalan). */
    #[Url(as: 'rentang', except: 'bulan')]
    public string $range = 'bulan';

    public function setRange(string $range): void
    {
        $this->range = $range === 'hari' ? 'hari' : 'bulan';
    }

    public function isTodayView(): bool
    {
        return $this->range === 'hari' && $this->currentMonth === today()->format('Y-m');
    }

    /**
     * Pengisian hari ini per unit: unit_id => [filled, total]. Hanya dibaca.
     *
     * @return array<int, array{filled: int, total: int}>
     */
    #[Computed]
    public function todayFill(): array
    {
        $unitIds = Unit::where('is_active', true)->pluck('id');

        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereIn('unit_id', $unitIds)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', today()->year))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $filledIds = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingsByUnit->flatten()->pluck('id'))
            ->whereDate('input_date', today())
            ->distinct()
            ->pluck('mapping_id')
            ->flip();

        $result = [];
        foreach ($unitIds as $unitId) {
            $ids = $mappingsByUnit->get($unitId, collect())->pluck('id');
            $result[$unitId] = [
                'filled' => $ids->filter(fn ($id) => $filledIds->has($id))->count(),
                'total' => $ids->count(),
            ];
        }

        return $result;
    }

    /** Pencarian nama atau kode unit di tabel level 1. Hanya menyaring tampilan. */
    #[Url(as: 'cari', except: '')]
    public string $unitSearch = '';

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = in_array($status, self::STATUS_FILTERS, true) ? $status : 'semua';
    }

    public function mount(): void
    {
        if (! $this->currentMonth || ! preg_match('/^\d{4}-\d{2}$/', $this->currentMonth)) {
            $this->currentMonth = now()->format('Y-m');

            return;
        }
        // Clamp to current month — disallow URL bypass to future months
        if (Carbon::parse($this->currentMonth.'-01')->startOfMonth()->isFuture()) {
            $this->currentMonth = now()->format('Y-m');
        }
    }

    #[Computed]
    public function graceDays(): int
    {
        return (int) Cache::remember(
            'setting:grace_period_days',
            now()->addHour(),
            fn () => Setting::get(SettingKey::GracePeriodDays)
        );
    }

    #[Computed]
    public function gracePeriodStats(): array
    {
        $today = today();
        $graceDays = $this->graceDays;

        // Only active when: viewing current month AND today is within grace period (days 1–graceDays)
        if ($this->currentMonth !== $today->format('Y-m') || $today->day > $graceDays) {
            return [];
        }

        $daysLeft = $graceDays - $today->day;
        $prevMonth = $today->copy()->subMonth();
        $prevYear = $prevMonth->year;
        $prevMonthNum = $prevMonth->month;
        $totalDays = $prevMonth->daysInMonth;

        $start = Carbon::create($prevYear, $prevMonthNum, 1)->startOfMonth();
        $end = Carbon::create($prevYear, $prevMonthNum, 1)->addMonth()->startOfMonth();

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
                // Yang dihitung adalah adanya baris, sama seperti kartu unit: 0/0 adalah
                // isian sah (ADR-011) dan indikator hitungan memang tanpa penyebut.
                if ($count >= $total) {
                    $filledDays++;
                }
            }

            return [
                'unit_code' => $unit->code,
                'unit_name' => $unit->name,
                'filled_days' => $filledDays,
                'total_days' => $totalDays,
                'pct' => $totalDays > 0 ? (int) round($filledDays / $totalDays * 100) : 0,
            ];
        })->filter()->values()->sortBy('pct')->values()->all();

        return [
            'daysLeft' => $daysLeft,
            'prevMonth' => $prevMonth->translatedFormat('F Y'),
            'units' => $unitStats,
        ];
    }

    #[Computed]
    public function gracePeriodDaysLeft(): ?int
    {
        $today = today();
        $graceDays = $this->graceDays;
        $daysLeft = $graceDays - $today->day;

        return ($daysLeft >= 0 && $today->day <= $graceDays) ? $daysLeft : null;
    }

    #[Computed]
    public function isMonthLocked(): bool
    {
        $deadline = Carbon::parse($this->currentMonth.'-01')->endOfMonth()->addDays($this->graceDays);

        return today()->gt($deadline);
    }

    // ─── Level 1 ──────────────────────────────────────────────────────────────

    #[Computed]
    public function unitStats(): Collection
    {
        [$year, $month] = explode('-', $this->currentMonth);
        $today = today();

        $currentMonthDate = Carbon::createFromDate($year, $month, 1);
        $isCurrentMonth = $currentMonthDate->isSameMonth($today);
        $daysElapsed = $isCurrentMonth ? $today->day : $currentMonthDate->daysInMonth;

        $units = Unit::where('is_active', true)->with('picUser')->orderBy('name')->get();
        $unitIds = $units->pluck('id');

        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereIn('unit_id', $unitIds)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');

        // Status periode per unit (hanya dibaca, untuk lencana di tabel).
        $periodsByUnit = SubmissionPeriod::withoutGlobalScope(UnitScope::class)
            ->whereIn('unit_id', $unitIds)
            ->where('period_month', (int) $month)
            ->where('period_year', (int) $year)
            ->get()
            ->keyBy('unit_id');

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = Carbon::create($year, $month, 1)->addMonth()->startOfMonth();

        $inputsByMapping = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $allMappingIds)
            ->where('input_date', '>=', $start)
            ->where('input_date', '<', $end)
            ->select(['mapping_id', 'input_date', 'denominator_value', 'created_at', 'updated_at'])
            ->get()
            ->groupBy('mapping_id');

        return $units->map(function (Unit $unit) use ($mappingsByUnit, $inputsByMapping, $daysElapsed, $today, $periodsByUnit) {
            $periodState = self::periodState($periodsByUnit->get($unit->id));

            $unitMappingIds = $mappingsByUnit->get($unit->id, collect())->pluck('id');
            $totalMappings = $unitMappingIds->count();

            if ($unitMappingIds->isEmpty()) {
                return [
                    'unit' => $unit,
                    'status' => 'no_indicator',
                    'days_filled' => 0,
                    'days_elapsed' => $daysElapsed,
                    'total_mappings' => 0,
                    'last_input' => null,
                    'pic' => $unit->picUser,
                    'period_state' => $periodState,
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
                    $dateToInputs->get($dateStr)->push((object) [
                        'mapping_id' => $mappingId,
                        'denominator_value' => $input->denominator_value,
                        'created_at' => $input->created_at,
                        'updated_at' => $input->updated_at,
                    ]);
                }
            }

            $daysFilled = 0;
            $lastInputAt = null;

            foreach ($dateToInputs as $date => $inputs) {
                $d = Carbon::parse($date);
                $allFilled = $inputs->unique('mapping_id')->count() >= $totalMappings;
                if ($d->lte($today) && $allFilled) {
                    $daysFilled++;
                }

                $latestActivity = $inputs
                    ->map(fn ($input) => Carbon::parse($input->updated_at ?? $input->created_at ?? $date))
                    ->sort()
                    ->last();

                if ($latestActivity && ($lastInputAt === null || $latestActivity->gt($lastInputAt))) {
                    $lastInputAt = $latestActivity;
                }
            }

            $status = match (true) {
                $daysFilled === 0 => 'belum',
                $daysFilled < $daysElapsed => 'sebagian',
                default => 'lengkap',
            };

            return [
                'unit' => $unit,
                'status' => $status,
                'days_filled' => $daysFilled,
                'days_elapsed' => $daysElapsed,
                'total_mappings' => $totalMappings,
                'last_input' => $lastInputAt,
                'pic' => $unit->picUser,
                'period_state' => $periodState,
            ];
        });
    }

    /**
     * Ringkas status periode unit untuk lencana: rejected → perlu perbaikan,
     * pending → menunggu validasi, approved → tervalidasi, tertutup → terkunci.
     * Null bila periode belum ada atau masih terbuka tanpa status validasi.
     */
    public static function periodState(?SubmissionPeriod $period): ?string
    {
        if (! $period) {
            return null;
        }

        return match (true) {
            $period->validation_status === 'rejected' => 'perlu_perbaikan',
            $period->validation_status === 'pending' => 'menunggu_validasi',
            $period->validation_status === 'approved' => 'tervalidasi',
            ! $period->is_effectively_open => 'terkunci',
            default => null,
        };
    }

    public function selectUnit(int $unitId): void
    {
        $this->selectedUnitId = $unitId;
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->editModeUnlocked = false;
        $this->level = 2;
        unset($this->unitStats, $this->matrixData);
    }

    // ─── Level 2 — Calendar ───────────────────────────────────────────────────

    #[Computed]
    public function calendarDays(): array
    {
        if (! $this->selectedUnitId) {
            return [];
        }

        [$year, $month] = explode('-', $this->currentMonth);
        $date = Carbon::createFromDate($year, $month, 1);
        $today = today();

        $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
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

        $days = [];
        $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY);
        $endOfWeek = $date->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $current = $startOfWeek->copy();

        while ($current <= $endOfWeek) {
            $isCurrentMonth = $current->month == (int) $month;
            $isToday = $current->isToday();
            $isFuture = $current->gt($today);
            $dateString = $current->format('Y-m-d');

            $status = 'empty';
            if ($isCurrentMonth && ! $isFuture) {
                $filledCount = $inputsByDate->get($dateString, collect())
                    ->pluck('mapping_id')->unique()->count();

                $status = match (true) {
                    $filledCount === 0 => 'empty',
                    $filledCount < $totalMappings => 'partial',
                    default => 'full',
                };
            }

            $dotColor = match ($status) {
                'full' => $isToday ? 'bg-white' : 'bg-emerald-500',
                'partial' => $isToday ? 'bg-amber-200' : 'bg-amber-400',
                'empty' => ($isCurrentMonth && ! $isFuture) ? ($isToday ? 'bg-gray-100' : 'bg-gray-300') : false,
                default => false,
            };

            $base = 'flex flex-col items-center justify-center text-sm rounded-lg h-14 transition ';
            $cellClass = match (true) {
                ! $isCurrentMonth => $base.'text-gray-200 cursor-default',
                $isFuture => $base.'text-gray-300 cursor-default',
                $isToday => $base.'bg-primary-500 text-white font-bold shadow hover:bg-primary-600',
                default => $base.'hover:bg-gray-100 text-gray-700 font-medium cursor-pointer',
            };

            $days[] = [
                'date' => $dateString,
                'day' => $current->day,
                'is_current_month' => $isCurrentMonth,
                'is_today' => $isToday,
                'status' => $status,
                'disabled' => ! $isCurrentMonth || $isFuture,
                'cellClass' => $cellClass,
                'dotColor' => $dotColor,
            ];

            $current->addDay();
        }

        return $days;
    }

    #[Computed]
    public function calendarMonthLabel(): string
    {
        return Carbon::parse($this->currentMonth.'-01')->isoFormat('MMMM YYYY');
    }

    #[Computed]
    public function selectedUnitName(): string
    {
        return $this->unitStats
            ->firstWhere(fn ($s) => $s['unit']->id === $this->selectedUnitId)['unit']->name ?? '';
    }

    public function prevMonth(): void
    {
        $this->currentMonth = Carbon::parse($this->currentMonth.'-01')->subMonth()->format('Y-m');
        $this->selectedDate = null;
        $this->editModeUnlocked = false;
        unset($this->calendarDays);
    }

    public function nextMonth(): void
    {
        $next = Carbon::parse($this->currentMonth.'-01')->addMonth();
        if ($next->isFuture()) {
            return;
        }
        $this->currentMonth = $next->format('Y-m');
        $this->selectedDate = null;
        $this->editModeUnlocked = false;
        unset($this->calendarDays);
    }

    public function selectDate(string $date): void
    {
        $this->selectedDate = $date;
        $this->selectedMappingId = null;
        $this->level = 3;
        unset($this->indicatorList);
    }

    // ─── Level 2 — Matrix (indicators × days) ──────────────────────────────────

    #[Computed]
    public function matrixData(): array
    {
        if (! $this->selectedUnitId) {
            return [];
        }

        [$year, $month] = explode('-', $this->currentMonth);

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with(['bookIndicator.indicator'])
            ->get();

        if ($mappings->isEmpty()) {
            return [];
        }

        $mappingIds = $mappings->pluck('id');

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = Carbon::create($year, $month, 1)->addMonth()->startOfMonth();

        $allInputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingIds)
            ->where('input_date', '>=', $start)
            ->where('input_date', '<', $end)
            ->get()
            ->groupBy('mapping_id');

        $daysInMonth = Carbon::createFromDate($year, $month, 1)->daysInMonth;
        $today = today();

        $rows = [];
        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
            ['target' => $target, 'target_type' => $targetType] = BookIndicator::resolveTarget($snapshot, $indicator);
            $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

            $mappingInputs = $allInputs->get($mapping->id, collect())
                ->keyBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

            $days = [];
            $totalN = 0;
            $totalD = 0;
            $hariDenganData = 0;

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $carbon = Carbon::parse($date);
                $input = $mappingInputs->get($date);
                $isFuture = $carbon->gt($today);

                $n = $input?->numerator_value;
                $d = $input?->denominator_value;
                $capaian = $input === null ? null : $satuan->hitung((float) $n, (float) $d);

                if ($capaian !== null) {
                    $hariDenganData++;
                    $totalN += $n;
                    $totalD += (float) $d;
                }

                $status = null;
                if ($capaian !== null && $target !== null) {
                    $status = TargetType::from($targetType)->isAchieved($capaian, $target) ? 'Tercapai' : 'Tidak Tercapai';
                }

                $days[$day] = [
                    'date' => $date,
                    'n' => $n,
                    'd' => $d,
                    'capaian' => $capaian,
                    'capaian_label' => $satuan->format($capaian),
                    'satuan' => $satuan->value,
                    'is_absolute' => $satuan->isAbsolute(),
                    'status' => $status,
                    'empty' => $input === null,
                    // Indikator hitungan tidak punya penyebut, jadi 0 adalah hasil sah,
                    // bukan penanda "tidak ada pasien".
                    'no_patient' => ! $satuan->isAbsolute() && $input !== null && (float) $n == 0 && (float) $d == 0,
                    'future' => $isFuture,
                    'admin_edited' => $input && (
                        $input->notes === '__admin_edit__' ||
                        str_starts_with($input->notes ?? '', '__admin:')
                    ),
                ];
            }

            $akumulasi = $hariDenganData > 0 ? $satuan->hitung((float) $totalN, (float) $totalD) : null;
            $akumulasiStatus = null;
            if ($akumulasi !== null && $target !== null) {
                $akumulasiStatus = TargetType::from($targetType)->isAchieved($akumulasi, $target) ? 'Tercapai' : 'Tidak Tercapai';
            }

            $rows[] = [
                'mapping_id' => $mapping->id,
                'judul' => $indicator->judul_indikator,
                'kode' => $indicator->kode_indikator ?? '',
                'target' => $target,
                'target_type' => $targetType,
                'target_label' => $target !== null ? $satuan->targetLabel($target, TargetType::from($targetType), BookIndicator::resolveBolehLebih($snapshot)) : '—',
                'satuan' => $satuan->value,
                'is_absolute' => $satuan->isAbsolute(),
                'satuan_suffix' => $satuan->suffix(),
                'days' => $days,
                'total_n' => $totalN,
                'total_d' => $totalD,
                'akumulasi_capaian' => $akumulasi,
                'akumulasi_label' => $satuan->format($akumulasi),
                'akumulasi_status' => $akumulasiStatus,
            ];
        }

        return $rows;
    }

    #[Computed]
    public function matrixDaysInMonth(): int
    {
        [$year, $month] = explode('-', $this->currentMonth);

        return Carbon::createFromDate($year, $month, 1)->daysInMonth;
    }

    #[Computed]
    public function matrixTodayDay(): ?int
    {
        $today = today();
        [$year, $month] = explode('-', $this->currentMonth);

        if ((int) $year === $today->year && (int) $month === $today->month) {
            return $today->day;
        }

        return null;
    }

    public function openEditFromMatrix(int $mappingId, string $date): void
    {
        $this->selectedMappingId = $mappingId;
        $this->openEdit($date);
    }

    // ─── Legacy Level 3 — Indicator List (kept for backward compat) ───────────

    #[Computed]
    public function indicatorList(): array
    {
        if (! $this->selectedUnitId || ! $this->selectedDate) {
            return [];
        }

        [$year] = explode('-', $this->currentMonth);
        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with(['bookIndicator.indicator'])
            ->get();

        $mappingIds = $mappings->pluck('id');

        $dayInputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappingIds)
            ->where('input_date', $this->selectedDate)
            ->get()
            ->keyBy('mapping_id');

        $list = [];
        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $dayInput = $dayInputs->get($mapping->id);
            $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
            ['target' => $target, 'target_type' => $targetType] = BookIndicator::resolveTarget($snapshot, $indicator);
            $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

            $n = $dayInput?->numerator_value;
            $d = $dayInput?->denominator_value;
            $capaian = $dayInput === null ? null : $satuan->hitung((float) $n, (float) $d);

            $status = null;
            if ($capaian !== null && $target !== null) {
                $status = TargetType::from($targetType)->isAchieved($capaian, $target) ? 'Tercapai' : 'Tidak Tercapai';
            }

            $dayStatus = match (true) {
                $dayInput === null => 'empty',
                ! $satuan->isAbsolute() && $dayInput->numerator_value == 0 && $dayInput->denominator_value == 0 => 'no_patient',
                default => 'filled',
            };

            $list[] = [
                'mapping_id' => $mapping->id,
                'judul' => $indicator->judul_indikator,
                'n' => $n,
                'd' => $d,
                'capaian' => $capaian,
                'capaian_label' => $satuan->format($capaian),
                'target' => $target,
                'target_type' => $targetType,
                'target_label' => $satuan->targetLabel($target, TargetType::from($targetType), BookIndicator::resolveBolehLebih($snapshot)),
                'satuan' => $satuan->value,
                'is_absolute' => $satuan->isAbsolute(),
                'status' => $status,
                'day_status' => $dayStatus,
            ];
        }

        return $list;
    }

    public function selectMapping(int $mappingId): void
    {
        $this->selectedMappingId = $mappingId;
        $this->level = 4;
        unset($this->indicatorDetail);
    }

    // ─── Legacy Level 4 — Indicator Detail (kept for backward compat) ─────────

    #[Computed]
    public function indicatorDetail(): array
    {
        if (! $this->selectedMappingId) {
            return [];
        }

        $mapping = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with(['bookIndicator.indicator', 'unit.picUser'])
            ->find($this->selectedMappingId);

        if (! $mapping) {
            return [];
        }

        $indicator = $mapping->bookIndicator->indicator;
        $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
        ['target' => $target, 'target_type' => $targetType] = BookIndicator::resolveTarget($snapshot, $indicator);
        $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

        [$year, $month] = explode('-', $this->currentMonth);

        $inputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->where('mapping_id', $this->selectedMappingId)
            ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
            ->where('input_date', '<', Carbon::create($year, $month, 1)->addMonth()->startOfMonth())
            ->orderBy('input_date')
            ->get()
            ->keyBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

        $daysInMonth = Carbon::createFromDate($year, $month, 1)->daysInMonth;
        $today = today();
        $dailyRows = [];
        $totalN = 0;
        $totalD = 0;
        $hariDenganData = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $carbon = Carbon::parse($date);
            $input = $inputs->get($date);
            $isFuture = $carbon->gt($today);

            $n = $input?->numerator_value;
            $d = $input?->denominator_value;
            $capaian = $input === null ? null : $satuan->hitung((float) $n, (float) $d);

            if ($capaian !== null) {
                $hariDenganData++;
                $totalN += $n;
                $totalD += (float) $d;
            }

            $dailyRows[] = [
                'date' => $date,
                'day' => $day,
                'n' => $n,
                'd' => $d,
                'capaian' => $capaian,
                'capaian_label' => $satuan->format($capaian),
                'filled' => $input !== null,
                'future' => $isFuture,
                'admin_edited' => $input && (
                    $input->notes === '__admin_edit__' ||
                    str_starts_with($input->notes ?? '', '__admin:')
                ),
            ];
        }

        $akumulasi = $hariDenganData > 0 ? $satuan->hitung((float) $totalN, (float) $totalD) : null;
        $akumulasiStatus = null;
        if ($akumulasi !== null && $target !== null) {
            $akumulasiStatus = TargetType::from($targetType)->isAchieved($akumulasi, $target) ? 'Tercapai' : 'Tidak Tercapai';
        }

        return [
            'indicator' => $indicator,
            'snapshot' => $snapshot,
            'target' => $target,
            'target_type' => $targetType,
            'target_label' => $satuan->targetLabel($target, TargetType::from($targetType), BookIndicator::resolveBolehLebih($snapshot)),
            'satuan' => $satuan->value,
            'is_absolute' => $satuan->isAbsolute(),
            'daily_rows' => $dailyRows,
            'akumulasi' => $akumulasi,
            'akumulasi_label' => $satuan->format($akumulasi),
            'akumulasi_status' => $akumulasiStatus,
            'unit' => $mapping->unit,
            'pic' => $mapping->unit->picUser,
        ];
    }

    // ─── WA Reminder Per Unit ────────────────────────────────────────────────

    public bool $showWaModal = false;

    public ?int $waTargetUnitId = null;

    public string $waMessage = '';

    public function openWaModal(int $unitId): void
    {
        $this->waTargetUnitId = $unitId;
        unset($this->waModalData);

        // Pre-fill textarea dengan template yang sudah di-render
        $this->waMessage = $this->buildWaPreview($unitId);
        $this->showWaModal = true;
    }

    private function buildWaPreview(int $unitId): string
    {
        $template = WaTemplate::where('event_type', WaEventType::ManualReminder->value)
            ->where('is_active', true)
            ->first();

        if (! $template) {
            return '';
        }

        $unit = Unit::with('picUser')->find($unitId);
        if (! $unit) {
            return $template->body;
        }

        [$year, $mon] = explode('-', $this->currentMonth);
        $targetMonth = Carbon::createFromDate((int) $year, (int) $mon, 1);
        $graceDays = $this->graceDays;

        $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unit->id)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->pluck('id');

        $filledDays = $mappingIds->isNotEmpty()
            ? DailyInput::withoutGlobalScope(MappingUnitScope::class)
                ->whereIn('mapping_id', $mappingIds)
                ->where('input_date', '>=', $targetMonth->copy()->startOfMonth())
                ->where('input_date', '<', $targetMonth->copy()->addMonth()->startOfMonth())
                ->select('input_date')
                ->groupBy('input_date')
                ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$mappingIds->count()])
                ->count()
            : 0;

        $context = [
            'app_url' => WaEventType::ManualReminder->appUrl(),
            'unit_name' => $unit->name,
            'pic_name' => $unit->picUser?->name ?? '-',
            'month_year' => $targetMonth->translatedFormat('F Y'),
            'deadline' => today()->copy()->startOfMonth()->addDays($graceDays - 1)->translatedFormat('d F Y'),
            'incomplete_count' => $targetMonth->daysInMonth - $filledDays,
        ];

        $body = $template->body;
        foreach ($context as $key => $value) {
            $body = str_replace('{{'.$key.'}}', (string) $value, $body);
        }

        return $body;
    }

    #[Computed]
    public function waModalData(): array
    {
        if (! $this->waTargetUnitId) {
            return [];
        }

        $unit = Unit::with('picUser')->find($this->waTargetUnitId);
        if (! $unit) {
            return [];
        }

        $template = WaTemplate::where('event_type', WaEventType::ManualReminder->value)
            ->where('is_active', true)
            ->first();

        [$year, $mon] = explode('-', $this->currentMonth);
        $targetMonth = Carbon::createFromDate((int) $year, (int) $mon, 1);

        return [
            'unit' => $unit,
            'pic' => $unit->picUser,
            'template' => $template,
            'context' => [
                ['label' => 'nama unit',    'value' => $unit->name],
                ['label' => 'nama PIC',     'value' => $unit->picUser?->name ?? '-'],
                ['label' => 'bulan',        'value' => $targetMonth->translatedFormat('F Y')],
                ['label' => 'deadline',     'value' => today()->startOfMonth()->addDays($this->graceDays - 1)->translatedFormat('d F Y')],
            ],
        ];
    }

    public function sendWaReminder(): void
    {
        $this->validate(
            ['waMessage' => ['required', 'string', 'min:10']],
            ['waMessage.required' => 'Pesan tidak boleh kosong.',
                'waMessage.min' => 'Pesan terlalu singkat (min. 10 karakter).']
        );

        $data = $this->waModalData;
        if (empty($data) || ! $data['pic']?->phone_number) {
            return;
        }

        $service = app(WaNotificationService::class);

        $log = $service->dispatchDirect(
            phone: $data['pic']->phone_number,
            message: $this->waMessage,
            unitId: $data['unit']->id,
            triggerLabel: 'manual_reminder_livewire',
            triggeredByUserId: Auth::id(),
        );

        $outcome = $service->describeOutcome($log);

        if ($outcome['color'] !== 'success') {
            Notification::make()->title($outcome['title'])->status($outcome['color'])->send();

            return;
        }

        $this->showWaModal = false;
        $this->waTargetUnitId = null;
        $this->waMessage = '';
        unset($this->waModalData);

        Notification::make()
            ->title($outcome['title'])
            ->success()
            ->send();
    }

    // ─── Reopen Period ───────────────────────────────────────────────────────

    public ?int $selectedPeriodId = null;

    public string $reopenReason = '';

    public bool $showReopenModal = false;

    public function openReopenModal(int $unitId): void
    {
        $date = Carbon::parse($this->currentMonth.'-01');
        $period = SubmissionPeriod::withoutGlobalScopes()
            ->where('unit_id', $unitId)
            ->where('period_month', $date->month)
            ->where('period_year', $date->year)
            ->first();

        if (! $period) {
            Notification::make()->title('Periode belum ditemukan')->warning()->send();

            return;
        }

        $this->selectedPeriodId = $period->id;
        $this->reopenReason = '';
        $this->unlockPassword = '';
        $this->showReopenModal = true;
    }

    public function confirmUnlock(): void
    {
        $this->validate(
            ['reopenReason' => ['required', 'string', 'min:10']],
            ['reopenReason.required' => 'Alasan wajib diisi.', 'reopenReason.min' => 'Alasan minimal 10 karakter.']
        );

        $key = 'reopen-attempt:'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $this->addError('unlockPassword', "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.");

            return;
        }

        $this->validate(['unlockPassword' => ['required']], ['unlockPassword.required' => 'Password wajib diisi.']);

        if (! Auth::validate(['username' => Auth::user()->username, 'password' => $this->unlockPassword])) {
            RateLimiter::hit($key, 900);
            $remaining = max(0, 5 - RateLimiter::attempts($key));
            $hint = $remaining > 0 ? " Sisa {$remaining} percobaan." : ' Akun terkunci 15 menit.';
            $this->addError('unlockPassword', 'Password salah.'.$hint);

            return;
        }

        RateLimiter::clear($key);

        $period = SubmissionPeriod::withoutGlobalScopes()->find($this->selectedPeriodId);

        if ($period) {
            $period->update([
                'is_open' => true,
                'opened_at' => now(),
                'opened_by' => Auth::id(),
                'open_reason' => $this->reopenReason,
                'open_until' => now()->addDays(2),
            ]);

            activity('data')
                ->performedOn($period)
                ->causedBy(Auth::user())
                ->withProperties([
                    'subject_label' => "Periode {$period->period_month}/{$period->period_year}",
                    'change_reason' => $this->reopenReason,
                    'attributes' => ['is_open' => true],
                ])
                ->log('updated');

            $unit = $period->unit()->withoutGlobalScopes()->first();

            if ($unit) {
                app(WaNotificationService::class)->dispatchForUnit(
                    WaEventType::PeriodReopened,
                    $unit,
                    [
                        'unit_name' => $unit->name,
                        'pic_name' => $unit->picUser?->name ?? '-',
                        'month_year' => Carbon::create($period->period_year, $period->period_month, 1)->locale('id')->translatedFormat('F Y'),
                        'reason' => $this->reopenReason,
                        'opened_by' => Auth::user()->name,
                    ]
                );
            }
        }

        $this->showReopenModal = false;
        $this->selectedPeriodId = null;
        $this->reopenReason = '';
        $this->unlockPassword = '';

        Notification::make()
            ->title('Periode berhasil dibuka')
            ->body('Unit operator dapat mengisi data kembali selama 48 jam.')
            ->success()
            ->send();

        unset($this->unitStats);
    }

    // ─── Admin Edit ──────────────────────────────────────────────────────────

    public bool $editModeUnlocked = false;

    public string $unlockPassword = '';

    public bool $showUnlockModal = false;

    public ?string $editingDate = null;

    public ?float $editN = null;

    public ?float $editD = null;

    public ?float $editOriginalN = null;

    public ?float $editOriginalD = null;

    public ?string $editOriginalUpdatedAt = null;

    public string $editReason = '';

    public bool $showEditModal = false;

    public ?int $timelinePeriodId = null;

    public bool $showTimelineModal = false;

    public function openTimeline(int $unitId): void
    {
        $date = Carbon::parse($this->currentMonth.'-01');
        $period = SubmissionPeriod::withoutGlobalScopes()
            ->where('unit_id', $unitId)
            ->where('period_month', $date->month)
            ->where('period_year', $date->year)
            ->first();

        if ($period) {
            $this->timelinePeriodId = $period->id;
            $this->showTimelineModal = true;
        }
    }

    public function closeTimeline(): void
    {
        $this->showTimelineModal = false;
        $this->timelinePeriodId = null;
    }

    public function openUnlock(): void
    {
        $this->unlockPassword = '';
        $this->showUnlockModal = true;
    }

    public function submitUnlock(): void
    {
        $key = 'unlock-attempt:'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $this->addError('unlockPassword', "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.");

            return;
        }

        $this->validate(['unlockPassword' => ['required']], [
            'unlockPassword.required' => 'Password wajib diisi.',
        ]);

        if (! Auth::validate(['username' => Auth::user()->username, 'password' => $this->unlockPassword])) {
            RateLimiter::hit($key, 900); // lock 15 menit setelah 5 percobaan
            $remaining = max(0, 5 - RateLimiter::attempts($key));
            $hint = $remaining > 0 ? " Sisa {$remaining} percobaan." : ' Akun terkunci 15 menit.';
            $this->addError('unlockPassword', 'Password salah.'.$hint);

            return;
        }

        RateLimiter::clear($key);
        $this->editModeUnlocked = true;
        $this->showUnlockModal = false;
        $this->unlockPassword = '';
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

        $this->editingDate = $date;
        $this->editN = $existing?->numerator_value;
        $this->editD = $existing?->denominator_value;
        $this->editOriginalN = $existing?->numerator_value;
        $this->editOriginalD = $existing?->denominator_value;
        $this->editOriginalUpdatedAt = $existing?->updated_at?->toJSON();
        $this->editReason = '';
        $this->showEditModal = true;
    }

    /** Indikator yang sedang dikoreksi berupa hitungan, jadi tidak punya penyebut. */
    #[Computed]
    public function editIsAbsolute(): bool
    {
        return IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with('bookIndicator.indicator')
            ->find($this->selectedMappingId)
            ?->bookIndicator?->satuan()->isAbsolute() ?? false;
    }

    public function saveEdit(): void
    {
        if (! auth()->user()?->hasRole('admin')) {
            $this->addError('editGeneral', 'Tidak diizinkan.');

            return;
        }

        $isAbsolute = $this->editIsAbsolute;
        $bolehLebih = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with('bookIndicator.indicator')
            ->find($this->selectedMappingId)
            ?->bookIndicator?->bolehMelebihi() ?? false;
        if ($isAbsolute) {
            $this->editD = null;
        }

        $rules = [
            'editN' => ['required', 'numeric', 'min:0', 'max:'.DailyInput::NILAI_MAKS],
            'editD' => $isAbsolute ? ['nullable'] : ['required', 'numeric', 'min:0', 'max:'.DailyInput::NILAI_MAKS],
        ];

        if ($this->isMonthLocked) {
            $rules['editReason'] = ['required', 'string', 'min:10'];
        }

        $this->validate($rules, [
            'editReason.required' => 'Alasan wajib diisi untuk periode terkunci.',
            'editReason.min' => 'Alasan minimal 10 karakter.',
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

        if ($bolehLebih && (float) $this->editD <= 0.0) {
            $this->addError('editD', 'Penyebut harus lebih dari 0 untuk indikator ini.');

            return;
        }

        if (! $isAbsolute && (float) $this->editD === 0.0 && (float) $this->editN > 0.0) {
            $this->addError('editN', 'Numerator harus 0 jika denominator 0.');

            return;
        }

        if (! $isAbsolute && ! $bolehLebih && $this->editN > $this->editD && $this->editD > 0) {
            $this->addError('editN', 'Numerator tidak boleh lebih besar dari denominator.');

            return;
        }

        $notes = $this->isMonthLocked ? '__admin:'.$this->editReason : '__admin_edit__';

        $currentInput = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->where('mapping_id', $this->selectedMappingId)
            ->where('input_date', $this->editingDate)
            ->first();

        if ($currentInput?->updated_at?->toJSON() !== $this->editOriginalUpdatedAt) {
            $this->addError('editGeneral', 'Data sudah berubah di sesi lain. Tutup lalu buka ulang form koreksi sebelum menyimpan.');

            return;
        }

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
                    'pic_name' => $mapping->unit->picUser?->name ?? '-',
                    'date' => Carbon::parse($this->editingDate)->translatedFormat('d F Y'),
                    'old_n' => $this->editOriginalN ?? '—',
                    'old_d' => $this->editOriginalD ?? '—',
                    'new_n' => $this->editN,
                    'new_d' => $this->editD ?? '-',
                    'reason' => $this->editReason ?: 'Koreksi data oleh admin',
                ]
            );
        }

        $this->showEditModal = false;
        $this->editingDate = null;
        $this->editOriginalUpdatedAt = null;
        $this->editReason = '';
        unset($this->indicatorDetail);
    }

    public function closeEdit(): void
    {
        $this->showEditModal = false;
        $this->editingDate = null;
        $this->editN = null;
        $this->editD = null;
        $this->editOriginalUpdatedAt = null;
        $this->editReason = '';
    }

    // ─── Navigation helpers ───────────────────────────────────────────────────

    public function backToLevel(int $level): void
    {
        $this->level = $level;
        $this->editModeUnlocked = false;
        if ($level <= 1) {
            $this->selectedUnitId = null;
            $this->selectedDate = null;
            $this->selectedMappingId = null;
            unset($this->unitStats, $this->matrixData, $this->matrixDaysInMonth, $this->matrixTodayDay);
        }
        if ($level <= 2) {
            $this->selectedDate = null;
            $this->selectedMappingId = null;
            unset($this->calendarDays, $this->matrixData, $this->matrixDaysInMonth, $this->matrixTodayDay);
        }
        if ($level <= 3) {
            $this->selectedMappingId = null;
            unset($this->indicatorList);
        }
    }

    public function backToIndicatorList(): void
    {
        $this->backToLevel(3);
    }

    public function render()
    {
        return view('livewire.admin.monitoring-pengisian');
    }
}
