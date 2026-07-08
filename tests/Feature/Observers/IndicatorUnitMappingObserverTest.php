<?php

namespace Tests\Feature\Observers;

use App\Enums\BookStatus;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndicatorUnitMappingObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_mapping_immediately_creates_the_current_month_period(): void
    {
        $unit = Unit::factory()->create();
        $book = Book::factory()->create(['status' => BookStatus::Active]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $this->assertDatabaseCount('submission_periods', 0);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        $this->assertDatabaseHas('submission_periods', [
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_open' => true,
        ]);
    }

    public function test_mapping_for_unit_without_active_book_does_not_create_a_period(): void
    {
        $unit = Unit::factory()->create();
        $book = Book::factory()->create(['status' => BookStatus::Draft]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        $this->assertDatabaseCount('submission_periods', 0);
    }
}
