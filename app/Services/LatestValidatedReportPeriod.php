<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookStatus;
use App\Models\Book;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\SubmissionPeriod;

/** Resolve a useful default month without treating an unfinished month as final. */
class LatestValidatedReportPeriod
{
    /** @return array{year:int, month:int, complete:bool} */
    public function resolve(): array
    {
        $book = Book::query()->where('status', BookStatus::Active)->orderByDesc('year')->first();

        if (! $book) {
            $previousMonth = today()->subMonthNoOverflow();
            $year = (int) (array_key_first(Book::availableYears()) ?? today()->year);

            return ['year' => $year, 'month' => $previousMonth->month, 'complete' => false];
        }

        $unitIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('is_active', true)
            ->whereHas('bookIndicator', fn ($query) => $query->where('book_id', $book->id))
            ->whereHas('unit', fn ($query) => $query->where('is_active', true))
            ->distinct()
            ->pluck('unit_id')
            ->all();

        $previousMonth = today()->subMonthNoOverflow();
        $fallback = [
            'year' => $book->year,
            'month' => $book->year < $previousMonth->year ? 12 : $previousMonth->month,
            'complete' => false,
        ];

        if ($unitIds === []) {
            return $fallback;
        }

        $periods = SubmissionPeriod::withoutGlobalScopes()
            ->where('book_id', $book->id)
            ->whereIn('unit_id', $unitIds)
            ->where(function ($query) use ($previousMonth): void {
                $query->where('period_year', '<', $previousMonth->year)
                    ->orWhere(fn ($query) => $query
                        ->where('period_year', $previousMonth->year)
                        ->where('period_month', '<=', $previousMonth->month));
            })
            ->selectRaw('period_year, period_month, COUNT(DISTINCT unit_id) AS unit_count, COUNT(DISTINCT CASE WHEN validation_status = ? THEN unit_id END) AS approved_count', ['approved'])
            ->groupBy('period_year', 'period_month')
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->get();

        $hasFallbackPeriod = false;

        foreach ($periods as $period) {
            $candidate = [
                'year' => (int) $period->period_year,
                'month' => (int) $period->period_month,
                'complete' => (int) $period->unit_count === count($unitIds)
                    && (int) $period->approved_count === count($unitIds),
            ];

            if ($candidate['complete']) {
                return $candidate;
            }

            if (! $hasFallbackPeriod) {
                $fallback = $candidate;
                $hasFallbackPeriod = true;
            }
        }

        return $fallback;
    }
}
