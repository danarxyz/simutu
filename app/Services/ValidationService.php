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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ValidationService
{
    public function __construct(
        private readonly WaNotificationService $waService,
    ) {}

    /**
     * Base query for mappings the given period is judged against.
     * Joins through book_indicators → books and scopes to the correct annual book.
     * No ->select() — callers add their own.
     *
     * A mapping counts for the period when it existed at the period start, or
     * when it already holds data for that period. The second half matters:
     * mapping rows are routinely created after the months they carry data for
     * (mass pemetaan, restored backups, training sessions). Gating on the
     * mapping age alone counted those periods as having zero indicators, so a
     * fully filled month never turned green and could never be submitted for
     * validation. Mappings added later with no data for the period stay out, so
     * mapping a new indicator still cannot retroactively mark a finished month
     * as incomplete.
     *
     * For the data entry screen use getInputableMappingQuery() instead.
     */
    public function getActiveMappingQuery(int $unitId, int $year, int $month): Builder
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfDay();
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth();

        return IndicatorUnitMapping::join(
            'book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id'
        )
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $unitId)
            ->where('books.year', $year)
            ->where(fn (Builder $q) => $q
                ->where('indicator_unit_mappings.created_at', '<=', $periodStart)
                ->orWhereExists(fn ($sub) => $sub
                    ->selectRaw('1')
                    ->from('daily_inputs')
                    ->whereColumn('daily_inputs.mapping_id', 'indicator_unit_mappings.id')
                    ->whereBetween('daily_inputs.input_date', [
                        $periodStart->toDateString(),
                        $periodEnd->toDateString(),
                    ])
                )
            );
    }

    /**
     * Mappings an operator may enter data for in the given period.
     *
     * Widens getActiveMappingQuery() to the end of the period so an indicator
     * mapped mid-month is still inputable for that month. Gating entry on the
     * period start hid those indicators from Input Harian entirely, which reads
     * as "this indicator refuses input" rather than "not configured yet", and
     * left a permanent hole in the month they were added.
     *
     * Deliberately NOT used for progress, validation or reminders: those keep
     * the period-start set so an indicator added late cannot retroactively mark
     * an already complete month as incomplete.
     */
    public function getInputableMappingQuery(int $unitId, int $year, int $month): Builder
    {
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->endOfDay();

        return IndicatorUnitMapping::join(
            'book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id'
        )
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $unitId)
            ->where('books.year', $year)
            ->where('indicator_unit_mappings.created_at', '<=', $periodEnd);
    }

    /**
     * @return array{filled_days: int, total_days: int, is_complete: bool, missing_dates: string[]}
     */
    public function getPeriodProgress(int $unitId, int $year, int $month): array
    {
        $cacheKey = "monitoring:progress:detail:{$unitId}:{$year}:{$month}";

        return Cache::remember($cacheKey, now()->addMinutes(15), function () use ($unitId, $year, $month) {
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
        });
    }

    public function canSubmit(SubmissionPeriod $period): bool
    {
        $periodDate = Carbon::create($period->period_year, $period->period_month, 1);

        if (! $periodDate->isPast() || $periodDate->isCurrentMonth()) {
            return false;
        }

        return in_array($period->validation_status, [null, 'rejected'], true);
    }

    /**
     * @return bool Apakah notifikasi WhatsApp diperkirakan langsung terkirim ke antrian
     *              (bukan tertahan/dilewati). Dipakai untuk menyusun pesan konfirmasi yang jujur.
     */
    public function submit(SubmissionPeriod $period, User $submitter): bool
    {
        $progress = $this->getPeriodProgress($period->unit_id, $period->period_year, $period->period_month);

        if (! $progress['is_complete']) {
            throw new \RuntimeException('Periode belum lengkap. '.count($progress['missing_dates']).' hari belum terisi.');
        }

        if (! $this->canSubmit($period)) {
            throw new \RuntimeException('Validasi tidak dapat diajukan saat ini.');
        }

        $notification = DB::transaction(function () use ($period, $submitter): array {
            $lockedPeriod = SubmissionPeriod::query()
                ->whereKey($period->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canSubmit($lockedPeriod)) {
                throw new \RuntimeException('Validasi tidak dapat diajukan saat ini.');
            }

            $wasRejected = $lockedPeriod->validation_status === 'rejected';
            $rejectedIndicatorNames = [];

            if ($wasRejected) {
                $rejectedIndicatorNames = $lockedPeriod->indicatorValidations()
                    ->where('status', 'rejected')
                    ->with('mapping.bookIndicator')
                    ->get()
                    ->map(fn (IndicatorValidation $validation): string => $validation->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator')
                    ->all();
            }

            $lockedPeriod->indicatorValidations()->delete();

            $lockedPeriod->update([
                'validation_status' => 'pending',
                'submitted_at' => now(),
                'submitted_by' => $submitter->id,
                'validated_by' => null,
                'validated_at' => null,
                'rejection_note' => null,
            ]);

            $lockedPeriod->loadMissing('unit.picUser');
            $monthYear = Carbon::create($lockedPeriod->period_year, $lockedPeriod->period_month)->translatedFormat('F Y');
            $monthParam = $lockedPeriod->period_year.'-'.str_pad((string) $lockedPeriod->period_month, 2, '0', STR_PAD_LEFT);
            $pjUrl = url('/unit/validasi-pengisian').'?unit_id='.$lockedPeriod->unit_id.'&month='.$monthParam;

            $eventName = $wasRejected ? 'validation_resubmitted' : 'validation_submitted';
            $properties = [
                'subject_label' => 'Periode '.$monthYear,
                'unit_name' => $lockedPeriod->unit->name,
                'month_year' => $monthYear,
            ];

            if ($wasRejected) {
                $properties['rejected_indicators'] = $rejectedIndicatorNames;
                $properties['previous_rejection_count'] = count($rejectedIndicatorNames);
            }

            activity('data')
                ->causedBy($submitter)
                ->performedOn($lockedPeriod)
                ->withProperties($properties)
                ->log($eventName);

            return [
                'unit' => $lockedPeriod->unit,
                'params' => [
                    'unit_name' => $lockedPeriod->unit->name,
                    'pic_name' => $lockedPeriod->unit->picUser?->name ?? '-',
                    'pengisi_name' => $submitter->name,
                    'month_year' => $monthYear,
                    'pj_url' => $pjUrl,
                ],
            ];
        });

        $waWillDeliver = $this->waService->willDeliverImmediately(WaEventType::ValidationRequested);

        $this->waService->dispatchForUnit(
            WaEventType::ValidationRequested,
            $notification['unit'],
            $notification['params'],
            triggeredByUserId: $submitter->id,
        );

        return (bool) $waWillDeliver;
    }

    /**
     * Approve a single indicator for the given pending period.
     */
    public function approveIndicator(SubmissionPeriod $period, int $mappingId, User $validator, ?string $note = null): void
    {
        DB::transaction(function () use ($period, $mappingId, $validator, $note): void {
            $lockedPeriod = $this->lockPendingPeriod($period);
            $mapping = $this->assertMappingBelongsToPeriod($lockedPeriod, $mappingId);

            $oldStatus = IndicatorValidation::where('submission_period_id', $lockedPeriod->id)
                ->where('mapping_id', $mappingId)
                ->value('status');

            $indicatorValidation = IndicatorValidation::updateOrCreate(
                ['submission_period_id' => $lockedPeriod->id, 'mapping_id' => $mappingId],
                [
                    'status' => 'approved',
                    'validated_by' => $validator->id,
                    'validated_at' => now(),
                    'note' => $note,
                ]
            );

            if ($oldStatus !== 'approved') {
                $mappingName = $mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';
                $monthYear = Carbon::create($lockedPeriod->period_year, $lockedPeriod->period_month)->translatedFormat('F Y');

                activity('data')
                    ->causedBy($validator)
                    ->performedOn($indicatorValidation)
                    ->withProperties([
                        'subject_label' => $mappingName.' — '.$monthYear,
                        'old_status' => $oldStatus,
                        'new_status' => 'approved',
                        'mapping_id' => $mappingId,
                        'mapping_name' => $mappingName,
                        'note' => $note,
                    ])
                    ->log('indicator_approved');
            }
        });
    }

    /**
     * Reject a single indicator for the given pending period.
     * Period stays pending until all indicators have been reviewed.
     */
    public function rejectIndicator(SubmissionPeriod $period, int $mappingId, User $validator, string $note): void
    {
        DB::transaction(function () use ($period, $mappingId, $validator, $note): void {
            $lockedPeriod = $this->lockPendingPeriod($period);
            $mapping = $this->assertMappingBelongsToPeriod($lockedPeriod, $mappingId);

            $oldStatus = IndicatorValidation::where('submission_period_id', $lockedPeriod->id)
                ->where('mapping_id', $mappingId)
                ->value('status');

            $indicatorValidation = IndicatorValidation::updateOrCreate(
                ['submission_period_id' => $lockedPeriod->id, 'mapping_id' => $mappingId],
                [
                    'status' => 'rejected',
                    'validated_by' => $validator->id,
                    'validated_at' => now(),
                    'note' => $note,
                ]
            );

            if ($oldStatus !== 'rejected') {
                $mappingName = $mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';
                $monthYear = Carbon::create($lockedPeriod->period_year, $lockedPeriod->period_month)->translatedFormat('F Y');

                activity('data')
                    ->causedBy($validator)
                    ->performedOn($indicatorValidation)
                    ->withProperties([
                        'subject_label' => $mappingName.' — '.$monthYear,
                        'old_status' => $oldStatus,
                        'new_status' => 'rejected',
                        'mapping_id' => $mappingId,
                        'mapping_name' => $mappingName,
                        'note' => $note,
                    ])
                    ->log('indicator_rejected');
            }
        });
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

    /**
     * Approve all active indicators that have no IndicatorValidation record yet.
     * Does NOT touch indicators that already have approved or rejected status.
     * Returns the number of indicators approved.
     */
    public function bulkApproveRemaining(SubmissionPeriod $period, User $validator): int
    {
        return DB::transaction(function () use ($period, $validator): int {
            $lockedPeriod = $this->lockPendingPeriod($period);

            $activeMappingIds = $this->getActiveMappingQuery($lockedPeriod->unit_id, $lockedPeriod->period_year, $lockedPeriod->period_month)
                ->select('indicator_unit_mappings.id')
                ->pluck('indicator_unit_mappings.id');

            $reviewedMappingIds = IndicatorValidation::where('submission_period_id', $lockedPeriod->id)
                ->whereIn('mapping_id', $activeMappingIds)
                ->pluck('mapping_id');

            $pendingMappingIds = $activeMappingIds->diff($reviewedMappingIds)->values();

            if ($pendingMappingIds->isEmpty()) {
                return 0;
            }

            $now = now();
            $monthYear = Carbon::create($lockedPeriod->period_year, $lockedPeriod->period_month)->translatedFormat('F Y');

            // Eager load mapping names to avoid N+1 in audit log
            $mappingNames = $this->getActiveMappingQuery($lockedPeriod->unit_id, $lockedPeriod->period_year, $lockedPeriod->period_month)
                ->whereIn('indicator_unit_mappings.id', $pendingMappingIds)
                ->select('indicator_unit_mappings.id', 'book_indicators.snapshot_data')
                ->get()
                ->keyBy('id')
                ->map(fn ($row) => $row->snapshot_data['judul_indikator'] ?? 'Indikator');

            $createdCount = 0;

            foreach ($pendingMappingIds as $mappingId) {
                // firstOrCreate is safe here: indicator_validations has UNIQUE(submission_period_id, mapping_id)
                // which DB-enforces idempotency if two requests race past the pending-IDs check above.
                $indicatorValidation = IndicatorValidation::firstOrCreate(
                    ['submission_period_id' => $lockedPeriod->id, 'mapping_id' => $mappingId],
                    [
                        'status' => 'approved',
                        'validated_by' => $validator->id,
                        'validated_at' => $now,
                        'note' => null,
                    ]
                );

                if ($indicatorValidation->wasRecentlyCreated) {
                    $createdCount++;
                    $mappingName = $mappingNames[$mappingId] ?? 'Indikator';

                    activity('data')
                        ->causedBy($validator)
                        ->performedOn($indicatorValidation)
                        ->withProperties([
                            'subject_label' => $mappingName.' — '.$monthYear,
                            'old_status' => null,
                            'new_status' => 'approved',
                            'mapping_id' => $mappingId,
                            'mapping_name' => $mappingName,
                        ])
                        ->log('indicator_approved');
                }
            }

            return $createdCount;
        });
    }

    private function assertMappingBelongsToPeriod(SubmissionPeriod $period, int $mappingId): IndicatorUnitMapping
    {
        $mapping = $this->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
            ->where('indicator_unit_mappings.id', $mappingId)
            ->select('indicator_unit_mappings.*')
            ->first();

        if (! $mapping) {
            throw new \RuntimeException('Mapping tidak valid untuk periode ini.');
        }

        $mapping->load('bookIndicator');

        return $mapping;
    }

    private function lockPendingPeriod(SubmissionPeriod $period): SubmissionPeriod
    {
        $lockedPeriod = SubmissionPeriod::query()
            ->whereKey($period->id)
            ->lockForUpdate()
            ->first();

        if (! $lockedPeriod || $lockedPeriod->validation_status !== 'pending') {
            throw new \RuntimeException('Periode tidak sedang menunggu validasi.');
        }

        return $lockedPeriod;
    }

    /**
     * Finalize the period: sets validation_status to approved/rejected, sends WA, records audit.
     * Idempotent: does nothing if period is not in pending status.
     * Guard: throws if not all indicators have been reviewed.
     */
    public function finalizePeriod(SubmissionPeriod $period, User $validator): void
    {
        if ($period->validation_status !== 'pending') {
            return;
        }

        $notification = DB::transaction(function () use ($period, $validator): ?array {
            $lockedPeriod = SubmissionPeriod::query()
                ->whereKey($period->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedPeriod || $lockedPeriod->validation_status !== 'pending') {
                return null;
            }

            $activeMappingIds = $this->getActiveMappingQuery($lockedPeriod->unit_id, $lockedPeriod->period_year, $lockedPeriod->period_month)
                ->select('indicator_unit_mappings.id')
                ->pluck('indicator_unit_mappings.id');

            $totalMappings = $activeMappingIds->count();

            $reviews = IndicatorValidation::where('submission_period_id', $lockedPeriod->id)
                ->whereIn('mapping_id', $activeMappingIds)
                ->get();

            if ($reviews->count() < $totalMappings) {
                throw new \RuntimeException('Belum semua indikator telah direview. Selesaikan review sebelum finalisasi.');
            }

            $lockedPeriod->loadMissing('unit.picUser', 'submittedBy');
            $monthYear = Carbon::create($lockedPeriod->period_year, $lockedPeriod->period_month)->translatedFormat('F Y');
            $monthParam = $lockedPeriod->period_year.'-'.str_pad((string) $lockedPeriod->period_month, 2, '0', STR_PAD_LEFT);
            $inputUrl = url('/unit/input-harian').'?unit_id='.$lockedPeriod->unit_id.'&month='.$monthParam;

            $rejected = $reviews->where('status', 'rejected');

            if ($rejected->isNotEmpty()) {
                $rejected->load('mapping.bookIndicator');

                $rejectionLines = $rejected->map(function ($rv) {
                    $name = $rv->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';

                    return '• '.$name.': '.($rv->note ? strip_tags($rv->note) : '-');
                })->join("\n");

                $lockedPeriod->update([
                    'validation_status' => 'rejected',
                    'rejection_note' => $rejectionLines,
                    'validated_by' => $validator->id,
                    'validated_at' => now(),
                ]);

                activity('data')
                    ->causedBy($validator)
                    ->performedOn($lockedPeriod)
                    ->withProperties([
                        'subject_label' => 'Periode '.$monthYear,
                        'unit_name' => $lockedPeriod->unit->name,
                        'month_year' => $monthYear,
                        'reviewed_indicator_count' => $reviews->count(),
                        'rejected_indicator_count' => $rejected->count(),
                    ])
                    ->log('validation_rejected');

                return [
                    'event' => WaEventType::ValidationRejected,
                    'unit' => $lockedPeriod->unit,
                    'params' => [
                        'unit_name' => $lockedPeriod->unit->name,
                        'pic_name' => $lockedPeriod->unit->picUser?->name ?? '-',
                        'pengisi_name' => $lockedPeriod->submittedBy?->name ?? '-',
                        'month_year' => $monthYear,
                        'notes' => $rejectionLines,
                        'input_url' => $inputUrl,
                    ],
                ];
            }

            $lockedPeriod->update([
                'validation_status' => 'approved',
                'validated_by' => $validator->id,
                'validated_at' => now(),
            ]);

            activity('data')
                ->causedBy($validator)
                ->performedOn($lockedPeriod)
                ->withProperties([
                    'subject_label' => 'Periode '.$monthYear,
                    'unit_name' => $lockedPeriod->unit->name,
                    'month_year' => $monthYear,
                    'reviewed_indicator_count' => $reviews->count(),
                ])
                ->log('validation_approved');

            return [
                'event' => WaEventType::ValidationApproved,
                'unit' => $lockedPeriod->unit,
                'params' => [
                    'unit_name' => $lockedPeriod->unit->name,
                    'pic_name' => $lockedPeriod->unit->picUser?->name ?? '-',
                    'pengisi_name' => $lockedPeriod->submittedBy?->name ?? '-',
                    'month_year' => $monthYear,
                    'notes' => '-',
                    'input_url' => $inputUrl,
                ],
            ];
        });

        if (! $notification) {
            return;
        }

        $this->waService->dispatchForUnit($notification['event'], $notification['unit'], $notification['params']);
    }
}
