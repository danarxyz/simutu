<?php

namespace App\Filament\Unit\Widgets;

use App\Enums\SettingKey;
use App\Models\AtlRecord;
use App\Models\DailyInput;
use App\Models\ExportSignature;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\RevisionRequest;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\User;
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

    protected int|string|array $columnSpan = 'full';

    // ─── State ───────────────────────────────────────────────────────────────

    public ?int $unitId = null;

    public string $unitLabel = '';

    public string $currentMonth = '';

    public string $greeting = '';

    public string $avatarInitials = '';

    public string $todayStatus = 'empty';

    public string $todayStr = '';

    public int $todayFilled = 0;

    public int $todayTotal = 0;

    public bool $periodOpen = false;

    public bool $periodExists = false;

    public ?int $periodId = null;

    public ?string $periodLockedAt = null;

    public ?int $pendingRequestId = null;

    public ?string $pendingRequestAge = null;

    public array $graceHint = [];

    public array $calendarDays = [];

    public int $filledDays = 0;

    public int $partialDays = 0;

    public int $totalActiveDays = 0;

    public string $monthLabel = '';

    // ─── Manager-only state ──────────────────────────────────────────────────

    public int $kelengkapanPersen = 0;

    public int $indikatorBawahTarget = 0;

    public int $pdsaActionCount = 0;

    public int $atlActionCount = 0;

    public int $ttdPendingCount = 0;

    public array $indicatorRows = [];

    public array $pdsaRows = [];

    public array $atlRows = [];

    public array $lastMonthSummary = [];

    /** Indikator yang belum diisi hari ini (nama saja), untuk daftar "Perlu diisi hari ini". */
    public array $todayPendingRows = [];

    /** Persentase indikator tercapai per bulan, 5 bulan terakhir yang sudah berlalu (pct null = belum ada data). */
    public array $trendRows = [];

    public string $periodDeadlineLabel = '';

    // ─── Boot ────────────────────────────────────────────────────────────────

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $unit = $user->units()->orderBy('units.name')->first();
        if (! $unit) {
            return;
        }

        $this->unitId = $unit->id;
        $this->unitLabel = "{$unit->code}, {$unit->name}";
        $this->currentMonth = now()->format('Y-m');
        $this->todayStr = today()->format('Y-m-d');
        $this->greeting = $this->getGreeting();
        $this->avatarInitials = $this->getAvatarInitials($user->name);

        $this->loadAll();
    }

    public function loadAll(): void
    {
        if (! $this->unitId) {
            return;
        }

        $this->refreshPeriodStatus();
        $this->refreshGraceHint();
        $this->refreshCalendarAndToday();

        if (Auth::user()->hasRole('penanggungjawab_unit')) {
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

        if (! $this->periodExists) {
            return 'period_missing';
        }

        if (! $this->periodOpen) {
            return 'locked';
        }

        return match ($this->todayStatus) {
            'full' => 'good',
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
            default => 'Selamat malam',
        };
    }

    private function getAvatarInitials(string $name): string
    {
        $words = array_filter(explode(' ', $name));
        if (count($words) >= 2) {
            return Str::upper(mb_substr($words[0], 0, 1).mb_substr(end($words), 0, 1));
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
            ->where('period_year', (int) $year)
            ->first();

        $this->periodOpen = $period?->is_effectively_open ?? false;
        $this->periodExists = $period !== null;
        $this->periodId = $period?->id;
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
                $this->pendingRequestAge = Carbon::parse($requestedAt)->diffForHumans(now(), true).' yang lalu';
            }
        }
    }

    private function refreshGraceHint(): void
    {
        $today = today();
        $graceDays = Setting::get(SettingKey::GracePeriodDays);

        $this->periodDeadlineLabel = $today->copy()
            ->addMonthNoOverflow()
            ->startOfMonth()
            ->addDays($graceDays - 1)
            ->translatedFormat('d F Y');

        // ── Case A: dalam grace period bulan lalu (H+1 s/d H+graceDays) ──
        $deadline = $today->copy()->startOfMonth()->addDays($graceDays - 1);
        $daysRemaining = $today->diffInDays($deadline, false);

        if ($daysRemaining >= 0 && $daysRemaining < $graceDays) {
            $prevMonth = $today->copy()->subMonth();
            $mappingSubquery = $this->buildMappingSubquery($prevMonth->year);
            $totalMappings = (clone $mappingSubquery)->count();
            $filledDays = 0;

            if ($totalMappings > 0) {
                $filledDays = DailyInput::selectRaw('DATE(input_date) as date, COUNT(DISTINCT mapping_id) as cnt')
                    ->whereIn('mapping_id', $mappingSubquery)
                    ->where('input_date', '>=', $prevMonth->copy()->startOfMonth())
                    ->where('input_date', '<', $prevMonth->copy()->addMonth()->startOfMonth())
                    ->groupByRaw('DATE(input_date)')
                    ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$totalMappings])
                    ->count();
            }

            $this->graceHint = [
                'prevMonthName' => $prevMonth->translatedFormat('F Y'),
                'label' => $daysRemaining === 0 ? 'HARI INI TERAKHIR!' : "Sisa {$daysRemaining} hari",
                'filledDays' => $filledDays,
                'totalDays' => $prevMonth->daysInMonth,
                'urgent' => $daysRemaining <= 1,
                'type' => 'grace',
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
                    'label' => $daysUntilMonthEnd === 0 ? 'Hari terakhir bulan ini!' : "Bulan berakhir {$daysUntilMonthEnd} hari lagi",
                    'filledDays' => $this->filledDays,
                    'totalDays' => $this->totalActiveDays,
                    'urgent' => false,
                    'type' => 'endofmonth',
                    'unfilledDays' => $unfilledDays,
                ];

                return;
            }
        }

        $this->graceHint = [];
    }

    private function refreshCalendarAndToday(): void
    {
        [$year, $month] = explode('-', $this->currentMonth);

        $this->monthLabel = Carbon::parse($this->currentMonth.'-01')
            ->translatedFormat('F Y');

        $mappingSubquery = $this->buildMappingSubquery((int) $year);
        $totalMappings = (clone $mappingSubquery)->count();

        $filledByDate = $totalMappings > 0
            ? DailyInput::selectRaw('DATE(input_date) as date, COUNT(DISTINCT mapping_id) as filled')
                ->whereIn('mapping_id', $mappingSubquery)
                ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
                ->where('input_date', '<', Carbon::create($year, $month, 1)->addMonth()->startOfMonth())
                ->groupByRaw('DATE(input_date)')
                ->pluck('filled', 'date')
            : collect();

        $filledToday = (int) ($filledByDate[$this->todayStr] ?? 0);
        $this->todayPendingRows = $this->buildTodayPendingRows($mappingSubquery);
        $this->todayFilled = $filledToday;
        $this->todayTotal = $totalMappings;
        $this->todayStatus = match (true) {
            $filledToday === 0 => 'empty',
            $filledToday < $totalMappings => 'partial',
            default => 'full',
        };

        $today = today();
        $date = Carbon::createFromDate($year, $month, 1);
        $cursor = $date->copy()->startOfWeek(Carbon::MONDAY);
        $end = $date->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $days = [];
        $filledCount = 0;
        $partialCount = 0;
        $activeCount = 0;

        while ($cursor <= $end) {
            $isCurrentMonth = $cursor->month === (int) $month;
            $isFuture = $cursor->gt($today);
            $dateStr = $cursor->format('Y-m-d');
            $status = 'outside';

            if ($isCurrentMonth && ! $isFuture) {
                $filled = (int) ($filledByDate[$dateStr] ?? 0);
                $status = match (true) {
                    $filled === 0 => 'empty',
                    $filled < $totalMappings => 'partial',
                    default => 'full',
                };
                $activeCount++;
                if ($status === 'full') {
                    $filledCount++;
                }
                if ($status === 'partial') {
                    $partialCount++;
                }
            } elseif ($isCurrentMonth && $isFuture) {
                $status = 'future';
            }

            $days[] = [
                'date' => $dateStr,
                'day' => $cursor->day,
                'status' => $status,
                'is_today' => $cursor->isToday(),
                'in_month' => $isCurrentMonth,
            ];

            $cursor->addDay();
        }

        $this->calendarDays = $days;
        $this->filledDays = $filledCount;
        $this->partialDays = $partialCount;
        $this->totalActiveDays = $activeCount;
    }

    private function buildTodayPendingRows(Builder $mappingSubquery): array
    {
        $ids = (clone $mappingSubquery)->pluck('indicator_unit_mappings.id')->all();

        if (empty($ids)) {
            return [];
        }

        $filledIds = DailyInput::whereIn('mapping_id', $ids)
            ->whereDate('input_date', $this->todayStr)
            ->pluck('mapping_id')
            ->all();

        $pendingIds = array_values(array_diff($ids, $filledIds));

        if (empty($pendingIds)) {
            return [];
        }

        return IndicatorUnitMapping::whereIn('id', $pendingIds)
            ->with('bookIndicator.indicator')
            ->get()
            ->map(fn ($m) => ['name' => $m->bookIndicator->indicator->judul_indikator ?? '-'])
            ->sortBy('name')
            ->values()
            ->toArray();
    }

    private function buildTrendRows(LaporanService $laporanService): array
    {
        $rows = [];

        for ($i = 5; $i >= 1; $i--) {
            $date = now()->startOfMonth()->subMonths($i);
            $ids = $this->buildMappingSubquery($date->year)
                ->pluck('indicator_unit_mappings.id')
                ->all();

            $pct = null;

            if (! empty($ids)) {
                $capaian = $laporanService->getCapaianBulananBulk($ids, $date->year, $date->month);
                $total = $capaian->count();
                $achieved = $capaian->filter(fn ($c) => $c['status'] === 'Tercapai')->count();
                $pct = $total > 0 && $capaian->contains(fn ($c) => $c['capaian_persen'] !== null)
                    ? round($achieved / $total * 100, 1)
                    : null;
            }

            $rows[] = [
                'label' => $date->translatedFormat('M'),
                'month' => $date->translatedFormat('F'),
                'pct' => $pct,
            ];
        }

        return $rows;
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
            $this->kelengkapanPersen = 0;
            $this->indikatorBawahTarget = 0;
            $this->pdsaActionCount = 0;
            $this->indicatorRows = [];
            $this->pdsaRows = [];

            return;
        }

        $mappingIds = $mappings->pluck('id')->all();

        /** @var LaporanService $laporanService */
        $laporanService = app(LaporanService::class);
        $capaianMap = $laporanService->getCapaianBulananBulk($mappingIds, (int) $year, (int) $month);

        $achieved = $capaianMap->filter(fn ($c) => $c['status'] === 'Tercapai')->count();
        $total = $capaianMap->count();

        $this->kelengkapanPersen = $total > 0 ? (int) round($achieved / $total * 100) : 0;
        $this->indikatorBawahTarget = $capaianMap->filter(fn ($c) => $c['status'] === 'Tidak Tercapai')->count();

        $this->indicatorRows = $mappings->map(function ($m) use ($capaianMap) {
            $c = $capaianMap[$m->id] ?? [];
            $rawTarget = $m->bookIndicator->snapshot_data['target_pencapaian'] ?? null;
            $target = $rawTarget !== null ? (float) $rawTarget : null;
            $capaian = $c['capaian_persen'] ?? null;
            $status = $c['status'] ?? null;

            $minimize = ($m->bookIndicator->snapshot_data['target_type'] ?? null) === 'minimize';

            // "Jauh dari target" untuk indikator minimal berarti jauh di ATAS batas.
            // Satu kejadian saat targetnya nol bukan "mendekati batas".
            $dot = match (true) {
                $status === 'Tercapai' => 'ok',
                $status !== 'Tidak Tercapai' => 'empty',
                $minimize ? $capaian > $target * 1.5 : $capaian < $target * 0.5 => 'low',
                default => 'warn',
            };

            return [
                'name' => $m->bookIndicator->indicator->judul_indikator
                    ?? '-',
                'capaian' => $capaian,
                'capaian_label' => $c['capaian_label'] ?? '-',
                'dot' => $dot,
            ];
        })
            // Angka beda satuan tidak bisa diurutkan bersama (0 kejadian bukan lebih
            // buruk dari 60%), jadi yang bermasalah didahulukan lewat statusnya.
            ->sortBy(fn (array $row): int => array_search($row['dot'], ['low', 'warn', 'empty', 'ok'], true))
            ->take(4)
            ->values()
            ->toArray();

        $this->pdsaActionCount = PdsaRecord::whereIn('mapping_id', $mappingIds)
            ->whereIn('status', ['pending', 'returned'])
            ->count();

        $this->pdsaRows = PdsaRecord::whereIn('mapping_id', $mappingIds)
            ->whereIn('status', ['pending', 'returned'])
            ->with('mapping.bookIndicator.indicator')
            ->orderByRaw("CASE status WHEN 'returned' THEN 1 WHEN 'submitted' THEN 2 ELSE 3 END")
            ->get()
            ->unique('mapping_id')
            ->take(3)
            ->map(fn ($p) => [
                'name' => $p->mapping->bookIndicator->indicator->judul_indikator ?? '-',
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
                'name' => $a->mapping->bookIndicator->indicator->judul_indikator ?? '-',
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
        $lastMonth = now()->subMonth();
        $lastMappingIds = $this->buildMappingSubquery($lastMonth->year)
            ->pluck('indicator_unit_mappings.id')
            ->all();

        if (! empty($lastMappingIds)) {
            $lastCapaian = $laporanService->getCapaianBulananBulk($lastMappingIds, $lastMonth->year, $lastMonth->month);
            $lastTotal = $lastCapaian->count();
            $lastAchieved = $lastCapaian->filter(fn ($c) => $c['status'] === 'Tercapai')->count();
            $this->lastMonthSummary = [
                'monthName' => $lastMonth->translatedFormat('F Y'),
                'achievedCount' => $lastAchieved,
                'notAchievedCount' => $lastTotal - $lastAchieved,
                'totalCount' => $lastTotal,
                'achievedPct' => $lastTotal > 0 ? (int) round($lastAchieved / $lastTotal * 100) : 0,
            ];
        }

        $this->trendRows = $this->buildTrendRows($laporanService);
    }
}
