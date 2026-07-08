<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookStatus;
use App\Models\Book;
use App\Models\SubmissionPeriod;
use App\Models\Unit;

class SubmissionPeriodService
{
    /**
     * Single source of truth for creating a unit's submission period for a given month.
     * Returns null when there is no active book or the unit has no indicator mapping in it,
     * since a period would be meaningless (nothing to input, nothing to calculate).
     */
    public function ensureForUnit(Unit $unit, ?int $month = null, ?int $year = null): ?SubmissionPeriod
    {
        $book = Book::where('status', BookStatus::Active)->first();

        if (! $book) {
            return null;
        }

        $hasMapping = $unit->mappings()
            ->whereHas('bookIndicator', fn ($query) => $query->where('book_id', $book->id))
            ->exists();

        if (! $hasMapping) {
            return null;
        }

        return SubmissionPeriod::firstOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => $month ?? now()->month,
            'period_year' => $year ?? now()->year,
        ], [
            'is_open' => true,
        ]);
    }

    /**
     * Ensures a submission period exists for every unit mapped into the given book.
     * Returns the number of units processed (periods created or already present).
     */
    public function ensureForBook(Book $book): int
    {
        $units = Unit::whereHas('mappings.bookIndicator', fn ($query) => $query->where('book_id', $book->id))->get();

        foreach ($units as $unit) {
            $this->ensureForUnit($unit);
        }

        return $units->count();
    }
}
