<?php

namespace App\Filament\Unit\Widgets;

use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\AtlRecord;
use App\Models\ExportSignature;
use App\Models\PdsaRecord;
use App\Models\RevisionRequest;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Services\LaporanService;
use Carbon\Carbon;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DashboardHeroWidget extends Widget
{
    protected string $view = 'filament.unit.widgets.dashboard-hero-widget';
    protected static ?int $sort = -10;
    protected int | string | array $columnSpan = 'full';

    // ─── State ───────────────────────────────────────────────────────────────

    public ?int    $unitId            = null;
    public string  $unitLabel         = '';
    public string  $currentMonth      = '';
    public string  $greeting          = '';
    public string  $avatarInitials    = '';

    public string  $todayStatus       = 'empty';
    public string  $todayStr          = '';
    public int     $todayFilled       = 0;
    public int     $todayTotal        = 0;

    public bool    $periodOpen        = false;
    public ?int    $periodId          = null;
    public ?string $periodLockedAt    = null;
    public ?int    $pendingRequestId  = null;
    public ?string $pendingRequestAge = null;

    public array   $graceHint         = [];

    public array   $calendarDays      = [];
    public int     $filledDays        = 0;
    public int     $partialDays       = 0;
    public int     $totalActiveDays   = 0;
    public string  $monthLabel        = '';

    // ─── Manager-only state ──────────────────────────────────────────────────

    public int    $kelengkapanPersen    = 0;
    public int    $indikatorBawahTarget = 0;
    public int    $pdsaActionCount      = 0;
    public int    $atlActionCount       = 0;
    public int    $ttdPendingCount      = 0;
    public array  $indicatorRows        = [];
    public array  $pdsaRows             = [];
    public array  $atlRows              = [];
    public array  $lastMonthSummary     = [];
    public string $periodDeadlineLabel  = '';

    // ─── Boot ────────────────────────────────────────────────────────────────

    public function mount(): void
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $unit = $user->units()->orderBy('units.name')->first();
        if (! $unit) return;

        $this->unitId          = $unit->id;
        $this->unitLabel       = "{$unit->code} — {$unit->name}";
        $this->currentMonth    = now()->format('Y-m');
        $this->todayStr        = today()->format('Y-m-d');
        $this->greeting        = $this->getGreeting();
        $this->avatarInitials  = $this->getAvatarInitials($user->name);

        $this->loadAll();
    }

    public function loadAll(): void
    {
        if (! $this->unitId) return;

        $this->refreshPeriodStatus();
        $this->refreshGraceHint();
        $this->refreshCalendarAndToday();

        if (Auth::user()->hasRole('unit_manager')) {
            $this->refreshManagerData();
        }
    }

    // ─── Hero state ──────────────────────────────────────────────────────────

    protected function getHeroState(): string
    {
        if ($this->todayTotal === 0) {
            return 'no_mapping';
        }

        if (! empty($this->graceHint) && ($this->graceHint['urgent'] ?? false)) {
            return 'urgent';
        }

        if (! $this->periodOpen) {
            return 'locked';
        }

        return match ($this->todayStatus) {
            'full'  => 'good',
            default => 'warn',
        };
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function getGreeting(): string
    {
        return match (true) {
            now()->hour < 12 => 'Selamat pagi',
            now()->hour < 15 => 'Selamat siang',
            now()->hour < 18 => 'Selamat sore',
            default          => 'Selamat malam',
        };
    }

    private function getAvatarInitials(string $name): string
    {
        $words = array_filter(explode(' ', $name));
        if (count($words) >= 2) {
            return Str::upper(mb_substr($words[0], 0, 1) . mb_substr(end($words), 0, 1));
        }
        return Str::upper(mb_substr($name, 0, 2));
    }

    // ─── Shared subquery ─────────────────────────────────────────────────────

    private function buildMappingSubquery(int $year): Builder
    {
        return IndicatorUnitMapping::join('book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id')
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $this->unitId)
            ->where('books.year', $year)
            ->select('indicator_unit_mappings.id');
    }

    // ─── Internal ────────────────────────────────────────────────────────────

    private function refreshPeriodStatus(): void
    {
        [$year, $month] = explode('-', $this->currentMonth);

        $period = SubmissionPeriod::where('unit_id', $this->unitId)
            ->where('period_month', (int) $month)
            ->where('period_year',  (int) $year)
            ->first();

        $this->periodOpen     = $period?->is_effectively_open ?? false;
        $this->periodId       = $period?->id;
        $this->periodLockedAt = $period?->locked_at
            ? Carbon::parse($period->locked_at)->translatedFormat('d M Y, H:i')
            : null;

        $this->pendingRequestId = $period
            ? RevisionRequest::where('submission_period_id', $period->id)
                ->where('status', 'pending')
                ->value('id')
            : null;

        $this->pendingRequestAge = null;
        if ($this->pendingRequestId) {
            $requestedAt = RevisionRequest::where('id', $this->pendingRequestId)->value('created_at');
            if ($requestedAt) {
                $this->pendingRequestAge = Carbon::parse($requestedAt)->diffForHumans(now(), true) . ' yang lalu';
            }
        }
    }

    private function refreshGraceHint(): void
    {
        $today     = today();
        $graceDays = (int) cache()->remember(
            'setting.grace_period_days',
            3600,
            fn () => Setting::where('key', 'grace_period_days')->value('value') ?: 5
        );

        $this->periodDeadlineLabel = $today->copy()
            ->addMonthNoOverflow()
            ->startOfMonth()
            ->addDays($graceDays - 1)
            ->translatedFormat('d F Y');

        // ── Case A: dalam grace period bulan lalu (H+1 s/d H+graceDays) ──
        $deadline      = $today->copy()->startOfMonth()->addDays($graceDays - 1);
        $daysRemaining = $today->diffInDays($deadline, false);

        if ($daysRemaining >= 0 && $daysRemaining < $graceDays) {
            $prevMonth       = $today->copy()->subMonth();
            $mappingSubquery = $this->buildMappingSubquery($prevMonth->year);
            $totalMappings   = (clone $mappingSubquery)->count();
            $filledDays      = 0;

            if ($totalMappings > 0) {
                $filledDays = DailyInput::selectRaw('DATE(input_date) as date, COUNT(DISTINCT mapping_id) as cnt')
                    ->whereIn('mapping_id', $mappingSubquery)
                    ->where('input_date', '>=', $prevMonth->copy()->startOfMonth())
                    ->where('input_date', '<',  $prevMonth->copy()->addMonth()->startOfMonth())
                    ->groupByRaw('DATE(input_date)')
                    ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$totalMappings])
                    ->count();
            }

            $this->graceHint = [
                'prevMonthName' => $prevMonth->translatedFormat('F Y'),
                'label'         => $daysRemaining === 0 ? 'HARI INI TERAKHIR!' : "Sisa {$daysRemaining} hari",
                'filledDays'    => $filledDays,
                'totalDays'     => $prevMonth->daysInMonth,
                'urgent'        => $daysRemaining <= 1,
                'type'          => 'grace',
            ];
            return;
        }

        // ── Case B: 3 hari terakhir bulan berjalan, pengisian belum 80% ──
        $daysUntilMonthEnd = $today->daysInMonth - $today->day;

        if ($daysUntilMonthEnd <= 2 && $this->totalActiveDays > 0) {
            $fillRate = $this->filledDays / $this->totalActiveDays;

            if ($fillRate < 0.8) {
                $unfilledDays = $this->totalActiveDays - $this->filledDays;
                $this->graceHint = [
                    'prevMonthName' => $today->translatedFormat('F Y'),
                    'label'         => $daysUntilMonthEnd === 0 ? 'Hari terakhir bulan ini!' : "Bulan berakhir {$daysUntilMonthEnd} hari lagi",
                    'filledDays'    => $this->filledDays,
                    'totalDays'     => $this->totalActiveDays,
                    'urgent'        => false,
                    'type'          => 'endofmonth',
                    'unfilledDays'  => $unfilledDays,
                ];
                return;
            }
        }

        $this->graceHint = [];
    }

    private function refreshCalendarAndToday(): void
    {
        [$year, $month] = explode('-', $this->currentMonth);

        $this->monthLabel = Carbon::parse($this->currentMonth . '-01')
            ->translatedFormat('F Y');

        $mappingSubquery = $this->buildMappingSubquery((int) $year);
        $totalMappings   = (clone $mappingSubquery)->count();

        $filledByDate = $totalMappings > 0
            ? DailyInput::selectRaw('DATE(input_date) as date, COUNT(DISTINCT mapping_id) as filled')
                ->whereIn('mapping_id', $mappingSubquery)
                ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
                ->where('input_date', '<',  Carbon::create($year, $month, 1)->addMonth()->startOfMonth())
                ->groupByRaw('DATE(input_date)')
                ->pluck('filled', 'date')
            : collect();

        $filledToday       = (int) ($filledByDate[$this->todayStr] ?? 0);
        $this->todayFilled = $filledToday;
        $this->todayTotal  = $totalMappings;
        $this->todayStatus = match (true) {
            $filledToday === 0            => 'empty',
            $filledToday < $totalMappings => 'partial',
            default                       => 'full',
        };

        $today  = today();
        $date   = Carbon::createFromDate($year, $month, 1);
        $cursor = $date->copy()->startOfWeek(Carbon::MONDAY);
        $end    = $date->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $days         = [];
        $filledCount  = 0;
        $partialCount = 0;
        $activeCount  = 0;

        while ($cursor <= $end) {
            $isCurrentMonth = $cursor->month === (int) $month;
            $isFuture       = $cursor->gt($today);
            $dateStr        = $cursor->format('Y-m-d');
            $status         = 'outside';

            if ($isCurrentMonth && ! $isFuture) {
                $filled = (int) ($filledByDate[$dateStr] ?? 0);
                $status = match (true) {
                    $filled === 0            => 'empty',
                    $filled < $totalMappings => 'partial',
                    default                  => 'full',
                };
                $activeCount++;
                if ($status === 'full')    $filledCount++;
                if ($status === 'partial') $partialCount++;
            } elseif ($isCurrentMonth && $isFuture) {
                $status = 'future';
            }

            $days[] = [
                'date'    => $dateStr,
                'day'     => $cursor->day,
                'status'  => $status,
                'is_today'=> $cursor->isToday(),
                'in_month'=> $isCurrentMonth,
            ];

            $cursor->addDay();
        }

        $this->calendarDays    = $days;
        $this->filledDays      = $filledCount;
        $this->partialDays     = $partialCount;
        $this->totalActiveDays = $activeCount;
    }

    private function refreshManagerData(): void
    {
        [$year, $month] = explode('-', $this->currentMonth);

        $mappings = IndicatorUnitMapping::join('book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id')
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $this->unitId)
            ->where('books.year', (int) $year)
            ->select('indicator_unit_mappings.id', 'indicator_unit_mappings.book_indicator_id', 'indicator_unit_mappings.unit_id')
            ->with(['bookIndicator.indicator'])
            ->get();

        if ($mappings->isEmpty()) {
            $this->kelengkapanPersen    = 0;
            $this->indikatorBawahTarget = 0;
            $this->pdsaActionCount      = 0;
            $this->indicatorRows        = [];
            $this->pdsaRows             = [];
            return;
        }

        $mappingIds = $mappings->pluck('id')->all();

        /** @var \App\Services\LaporanService $laporanService */
        $laporanService = app(LaporanService::class);
        $capaianMap     = $laporanService->getCapaianBulananBulk($mappingIds, (int) $year, (int) $month);

        $achieved = $capaianMap->filter(fn ($c) => $c['status'] === 'Tercapai')->count();
        $total    = $capaianMap->count();

        $this->kelengkapanPersen    = $total > 0 ? (int) round($achieved / $total * 100) : 0;
        $this->indikatorBawahTarget = $capaianMap->filter(fn ($c) => $c['status'] === 'Tidak Tercapai')->count();

        $this->indicatorRows = $mappings->map(function ($m) use ($capaianMap) {
            $c       = $capaianMap[$m->id] ?? [];
            $target  = (float) ($m->bookIndicator->snapshot_data['target_pencapaian'] ?? 0);
            $capaian = $c['capaian_persen'] ?? null;
            $status  = $c['status'] ?? null;

            $dot = match (true) {
                $status === 'Tercapai'                       => 'ok',
                $capaian !== null && $capaian < $target * 0.5 => 'low',
                $status === 'Tidak Tercapai'                 => 'warn',
                default                                      => 'empty',
            };

            return [
                'name'    => $m->bookIndicator->indicator->judul_indikator
                    ?? '-',
                'capaian' => $capaian,
                'dot'     => $dot,
            ];
        })
        ->sortBy('capaian')
        ->take(4)
        ->values()
        ->toArray();

        $this->pdsaActionCount = PdsaRecord::whereIn('mapping_id', $mappingIds)
            ->whereIn('status', ['pending', 'submitted', 'returned'])
            ->count();

        $this->pdsaRows = PdsaRecord::whereIn('mapping_id', $mappingIds)
            ->whereIn('status', ['pending', 'submitted', 'returned'])
            ->with('mapping.bookIndicator.indicator')
            ->orderByRaw("CASE status WHEN 'returned' THEN 1 WHEN 'submitted' THEN 2 ELSE 3 END")
            ->get()
            ->unique('mapping_id')
            ->take(3)
            ->map(fn ($p) => [
                'name'   => $p->mapping->bookIndicator->indicator->judul_indikator ?? '-',
                'status' => $p->status,
            ])
            ->values()
            ->toArray();

        // ATL
        $this->atlActionCount = AtlRecord::whereIn('mapping_id', $mappingIds)
            ->whereIn('status', ['pending', 'returned'])
            ->count();

        $this->atlRows = AtlRecord::whereIn('mapping_id', $mappingIds)
            ->whereIn('status', ['pending', 'returned'])
            ->with('mapping.bookIndicator.indicator')
            ->orderByRaw("CASE status WHEN 'returned' THEN 1 ELSE 2 END")
            ->get()
            ->unique('mapping_id')
            ->take(3)
            ->map(fn ($a) => [
                'name'   => $a->mapping->bookIndicator->indicator->judul_indikator ?? '-',
                'status' => $a->status,
            ])
            ->values()
            ->toArray();

        // Antrian TTD — dokumen yang menunggu tanda tangan user ini
        $this->ttdPendingCount = ExportSignature::where('user_id', Auth::id())
            ->where('slot', '!=', 'disusun_oleh')
            ->whereNull('signed_at')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->count();

        // Ringkasan bulan lalu
        $lastMonth    = now()->subMonth();
        $lastMappingIds = $this->buildMappingSubquery($lastMonth->year)
            ->pluck('indicator_unit_mappings.id')
            ->all();

        if (! empty($lastMappingIds)) {
            $lastCapaian  = $laporanService->getCapaianBulananBulk($lastMappingIds, $lastMonth->year, $lastMonth->month);
            $lastTotal    = $lastCapaian->count();
            $lastAchieved = $lastCapaian->filter(fn ($c) => $c['status'] === 'Tercapai')->count();
            $this->lastMonthSummary = [
                'monthName'        => $lastMonth->translatedFormat('F Y'),
                'achievedCount'    => $lastAchieved,
                'notAchievedCount' => $lastTotal - $lastAchieved,
                'totalCount'       => $lastTotal,
                'achievedPct'      => $lastTotal > 0 ? (int) round($lastAchieved / $lastTotal * 100) : 0,
            ];
        }

    }
}
