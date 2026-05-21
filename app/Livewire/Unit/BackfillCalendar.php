<?php

namespace App\Livewire\Unit;

use App\Enums\RevisionStatus;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

class BackfillCalendar extends Component
{
    public ?int $mappingId = null;
    public array $unitIds = [];

    public function mount(): void
    {
        $this->unitIds = Auth::user()->units->pluck('id')->all();
    }

    #[Computed]
    public function mappingOptions(): array
    {
        return IndicatorUnitMapping::with('bookIndicator.indicator', 'unit')
            ->whereIn('unit_id', $this->unitIds)
            ->get()
            ->mapWithKeys(fn ($m) => [
                $m->id => $m->bookIndicator->indicator->judul_indikator . ' (' . $m->unit->code . ')',
            ])
            ->all();
    }

    #[Computed]
    public function months(): array
    {
        $unitIds    = $this->unitIds;
        $today      = today();
        $thisMonth  = $today->copy()->startOfMonth();
        $prevMonth  = $today->copy()->subMonth()->startOfMonth();

        $periods = SubmissionPeriod::whereIn('unit_id', $unitIds)
            ->whereIn(
                DB::raw('(period_year * 100 + period_month)'),
                [
                    $prevMonth->year * 100 + $prevMonth->month,
                    $thisMonth->year * 100 + $thisMonth->month,
                ]
            )
            ->get()
            ->keyBy(fn ($p) => "{$p->period_year}-{$p->period_month}");

        $periodIds = $periods->pluck('id');
        $pendingRequests = RevisionRequest::whereIn('submission_period_id', $periodIds)
            ->where('status', RevisionStatus::Pending)
            ->get()
            ->keyBy('submission_period_id');

        // Existing inputs for both months
        $inputDates = $this->mappingId
            ? DailyInput::where('mapping_id', $this->mappingId)
                ->whereBetween('input_date', [
                    $prevMonth->format('Y-m-d'),
                    $today->format('Y-m-d'),
                ])
                ->pluck('input_date')
                ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
                ->flip()
                ->all()
            : [];

        return [
            $this->buildMonth($prevMonth, $periods, $pendingRequests, $inputDates, $today),
            $this->buildMonth($thisMonth, $periods, $pendingRequests, $inputDates, $today),
        ];
    }

    private function buildMonth(
        Carbon $start,
        \Illuminate\Support\Collection $periods,
        \Illuminate\Support\Collection $pendingRequests,
        array $inputDates,
        Carbon $today
    ): array {
        $key            = "{$start->year}-{$start->month}";
        $period         = $periods->get($key);
        $isOpen         = $period?->is_effectively_open ?? false;
        $hasPeriod      = $period !== null;
        $pendingRequest = $period ? $pendingRequests->get($period->id) : null;

        $days = [];
        $cursor = $start->copy();
        $endOfMonth = $start->copy()->endOfMonth();

        // Pad grid to start on Monday (ISO)
        $padStart = ($cursor->dayOfWeekIso - 1); // 0 = Monday
        for ($i = 0; $i < $padStart; $i++) {
            $days[] = null;
        }

        while ($cursor->lte($endOfMonth)) {
            $dateStr = $cursor->format('Y-m-d');
            $isFuture = $cursor->gt($today);
            $isToday  = $cursor->isSameDay($today);
            $hasInput = isset($inputDates[$dateStr]);

            $status = match (true) {
                $isFuture          => 'future',
                ! $hasPeriod       => 'no_period',
                ! $isOpen          => 'locked',
                $hasInput          => 'filled',
                default            => 'empty',
            };

            $days[] = [
                'date'     => $dateStr,
                'day'      => $cursor->day,
                'status'   => $status,
                'is_today' => $isToday,
            ];

            $cursor->addDay();
        }

        return [
            'label'           => $start->translatedFormat('F Y'),
            'year'            => $start->year,
            'month'           => $start->month,
            'is_open'         => $isOpen,
            'has_period'      => $hasPeriod,
            'period'          => $period,
            'pending_request' => $pendingRequest,
            'days'            => $days,
        ];
    }

    public function selectMapping(int $id): void
    {
        $this->mappingId = $id;
        unset($this->months); // clear computed cache
    }

    public function render()
    {
        return view('livewire.unit.backfill-calendar');
    }
}
