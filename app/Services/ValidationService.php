<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\WaEventType;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class ValidationService
{
    public function __construct(
        private readonly WaNotificationService $waService,
    ) {}

    /**
     * Base query for mappings that were active at the start of the given period.
     * Joins through book_indicators → books and scopes to the correct annual book.
     * No ->select() — callers add their own.
     */
    public function getActiveMappingQuery(int $unitId, int $year, int $month): Builder
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfDay();

        return IndicatorUnitMapping::join(
            'book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id'
        )
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $unitId)
            ->where('books.year', $year)
            ->where('indicator_unit_mappings.created_at', '<=', $periodStart);
    }

    /**
     * @return array{filled_days: int, total_days: int, is_complete: bool, missing_dates: string[]}
     */
    public function getPeriodProgress(int $unitId, int $year, int $month): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        $mappingIds = $this->getActiveMappingQuery($unitId, $year, $month)
            ->select('indicator_unit_mappings.id')
            ->pluck('indicator_unit_mappings.id');

        if ($mappingIds->isEmpty()) {
            return [
                'filled_days' => 0,
                'total_days' => $daysInMonth,
                'is_complete' => false,
                'missing_dates' => [],
            ];
        }

        $totalMappings = $mappingIds->count();
        $periodStart = Carbon::create($year, $month, 1)->startOfDay();
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth();

        $filledDates = DailyInput::selectRaw('DATE(input_date) as d')
            ->whereIn('mapping_id', $mappingIds)
            ->whereBetween('input_date', [$periodStart, $periodEnd])
            ->groupByRaw('DATE(input_date)')
            ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$totalMappings])
            ->pluck('d')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->all();

        $allDates = collect(range(1, $daysInMonth))
            ->map(fn ($d) => Carbon::create($year, $month, $d)->format('Y-m-d'))
            ->all();

        $missingDates = array_values(array_diff($allDates, $filledDates));

        return [
            'filled_days' => count($filledDates),
            'total_days' => $daysInMonth,
            'is_complete' => empty($missingDates),
            'missing_dates' => $missingDates,
        ];
    }

    public function canSubmit(SubmissionPeriod $period): bool
    {
        $periodDate = Carbon::create($period->period_year, $period->period_month, 1);

        if (! $periodDate->isPast() || $periodDate->isCurrentMonth()) {
            return false;
        }

        return in_array($period->validation_status, [null, 'rejected'], true);
    }

    public function submit(SubmissionPeriod $period, User $submitter): void
    {
        $progress = $this->getPeriodProgress($period->unit_id, $period->period_year, $period->period_month);

        if (! $progress['is_complete']) {
            throw new \RuntimeException('Periode belum lengkap. '.count($progress['missing_dates']).' hari belum terisi.');
        }

        if (! $this->canSubmit($period)) {
            throw new \RuntimeException('Validasi tidak dapat diajukan saat ini.');
        }

        $period->indicatorValidations()->delete();

        $period->update([
            'validation_status' => 'pending',
            'submitted_at' => now(),
            'submitted_by' => $submitter->id,
            'validated_by' => null,
            'validated_at' => null,
            'rejection_note' => null,
        ]);

        $period->loadMissing('unit.picUser');
        $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
        $monthParam = $period->period_year.'-'.str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
        $pjUrl = url('/unit/validasi-pengisian').'?unit_id='.$period->unit_id.'&month='.$monthParam;

        $this->waService->dispatchForUnit(WaEventType::ValidationRequested, $period->unit, [
            'unit_name' => $period->unit->name,
            'pic_name' => $period->unit->picUser?->name ?? '-',
            'pengisi_name' => $submitter->name,
            'month_year' => $monthYear,
            'pj_url' => $pjUrl,
        ]);
    }

    /**
     * Approve a single indicator for the given pending period.
     * If all indicators are now approved, auto-approves the period and sends WA.
     */
    public function approveIndicator(SubmissionPeriod $period, int $mappingId, User $validator, ?string $note = null): void
    {
        $this->assertMappingBelongsToPeriod($period, $mappingId);

        IndicatorValidation::updateOrCreate(
            ['submission_period_id' => $period->id, 'mapping_id' => $mappingId],
            [
                'status' => 'approved',
                'validated_by' => $validator->id,
                'validated_at' => now(),
                'note' => $note,
            ]
        );

        $this->checkAndFinalizePeriod($period, $validator);
    }

    /**
     * Reject a single indicator for the given pending period.
     * Period stays pending until all indicators have been reviewed.
     */
    public function rejectIndicator(SubmissionPeriod $period, int $mappingId, User $validator, string $note): void
    {
        $this->assertMappingBelongsToPeriod($period, $mappingId);

        IndicatorValidation::updateOrCreate(
            ['submission_period_id' => $period->id, 'mapping_id' => $mappingId],
            [
                'status' => 'rejected',
                'validated_by' => $validator->id,
                'validated_at' => now(),
                'note' => $note,
            ]
        );

        $this->checkAndFinalizePeriod($period, $validator);
    }

    /**
     * Returns mapping_id → ['status', 'note', 'validated_at'] for all reviewed indicators in a period.
     *
     * @return array<int, array{status: string, note: ?string, validated_at: string}>
     */
    public function getIndicatorValidationMap(SubmissionPeriod $period): array
    {
        return IndicatorValidation::where('submission_period_id', $period->id)
            ->get()
            ->keyBy('mapping_id')
            ->map(fn ($v) => [
                'status' => $v->status,
                'note' => $v->note,
                'validated_at' => $v->validated_at?->translatedFormat('d M Y, H:i'),
            ])
            ->toArray();
    }

    private function assertMappingBelongsToPeriod(SubmissionPeriod $period, int $mappingId): void
    {
        $exists = $this->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
            ->where('indicator_unit_mappings.id', $mappingId)
            ->exists();

        if (! $exists) {
            throw new \RuntimeException('Mapping tidak valid untuk periode ini.');
        }
    }

    /**
     * Finalize the period once all indicators have been reviewed.
     * If any are rejected → period rejected + WA with list of problems.
     * If all approved → period approved + WA.
     * If still incomplete → do nothing.
     */
    private function checkAndFinalizePeriod(SubmissionPeriod $period, User $validator): void
    {
        $activeMappingIds = $this->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
            ->select('indicator_unit_mappings.id')
            ->pluck('indicator_unit_mappings.id');

        $totalMappings = $activeMappingIds->count();

        $reviews = IndicatorValidation::where('submission_period_id', $period->id)
            ->whereIn('mapping_id', $activeMappingIds)
            ->get();

        if ($reviews->count() < $totalMappings) {
            return;
        }

        $period->loadMissing('unit.picUser', 'submittedBy');
        $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
        $monthParam = $period->period_year.'-'.str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
        $inputUrl = url('/unit/input-harian').'?month='.$monthParam;

        $rejected = $reviews->where('status', 'rejected');

        if ($rejected->isNotEmpty()) {
            $rejected->load('mapping.bookIndicator');

            $rejectionLines = $rejected->map(function ($rv) {
                $name = $rv->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';

                return '• '.$name.': '.($rv->note ? strip_tags($rv->note) : '-');
            })->join("\n");

            $period->update([
                'validation_status' => 'rejected',
                'rejection_note' => $rejectionLines,
                'validated_by' => $validator->id,
                'validated_at' => now(),
            ]);

            $this->waService->dispatchForUnit(WaEventType::ValidationRejected, $period->unit, [
                'unit_name' => $period->unit->name,
                'pic_name' => $period->unit->picUser?->name ?? '-',
                'pengisi_name' => $period->submittedBy?->name ?? '-',
                'month_year' => $monthYear,
                'notes' => $rejectionLines,
                'input_url' => $inputUrl,
            ]);

            return;
        }

        $period->update([
            'validation_status' => 'approved',
            'validated_by' => $validator->id,
            'validated_at' => now(),
        ]);

        $this->waService->dispatchForUnit(WaEventType::ValidationApproved, $period->unit, [
            'unit_name' => $period->unit->name,
            'pic_name' => $period->unit->picUser?->name ?? '-',
            'pengisi_name' => $period->submittedBy?->name ?? '-',
            'month_year' => $monthYear,
            'notes' => '-',
            'input_url' => $inputUrl,
        ]);
    }
}
