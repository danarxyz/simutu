<?php

namespace Tests\Feature\Services;

use App\Enums\BookStatus;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Services\SubmissionPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubmissionPeriodServiceTest extends TestCase
{
    use RefreshDatabase;

    private SubmissionPeriodService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SubmissionPeriodService;
    }

    private function mapUnitToActiveBook(Unit $unit): Book
    {
        $book = Book::factory()->create(['status' => BookStatus::Active]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
        ]);

        return $book;
    }

    public function test_ensure_for_unit_creates_period_when_unit_has_mapping(): void
    {
        $unit = Unit::factory()->create();
        $book = $this->mapUnitToActiveBook($unit);

        $period = $this->service->ensureForUnit($unit);

        $this->assertNotNull($period);
        $this->assertDatabaseHas('submission_periods', [
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_open' => true,
        ]);
    }

    public function test_ensure_for_unit_returns_null_when_unit_has_no_mapping(): void
    {
        $unit = Unit::factory()->create();
        Book::factory()->create(['status' => BookStatus::Active]);

        $period = $this->service->ensureForUnit($unit);

        $this->assertNull($period);
        $this->assertDatabaseCount('submission_periods', 0);
    }

    public function test_ensure_for_unit_returns_null_when_no_active_book(): void
    {
        $unit = Unit::factory()->create();
        Book::factory()->create(['status' => BookStatus::Draft]);

        $period = $this->service->ensureForUnit($unit);

        $this->assertNull($period);
        $this->assertDatabaseCount('submission_periods', 0);
    }

    public function test_ensure_for_unit_is_idempotent(): void
    {
        $unit = Unit::factory()->create();
        $this->mapUnitToActiveBook($unit);

        $first = $this->service->ensureForUnit($unit);
        $second = $this->service->ensureForUnit($unit);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('submission_periods', 1);
    }

    public function test_ensure_for_book_creates_periods_for_all_mapped_units(): void
    {
        $unitA = Unit::factory()->create();
        $unitB = Unit::factory()->create();
        $unmapped = Unit::factory()->create();

        $book = Book::factory()->create(['status' => BookStatus::Active]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        foreach ([$unitA, $unitB] as $unit) {
            IndicatorUnitMapping::factory()->create([
                'unit_id' => $unit->id,
                'book_indicator_id' => $bookIndicator->id,
            ]);
        }

        $created = $this->service->ensureForBook($book);

        $this->assertSame(2, $created);
        $this->assertDatabaseHas('submission_periods', ['unit_id' => $unitA->id]);
        $this->assertDatabaseHas('submission_periods', ['unit_id' => $unitB->id]);
        $this->assertDatabaseMissing('submission_periods', ['unit_id' => $unmapped->id]);
    }
}
