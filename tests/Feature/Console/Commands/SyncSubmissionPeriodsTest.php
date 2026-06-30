<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncSubmissionPeriodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_submission_periods_for_units_with_active_mappings()
    {
        // Arrange
        $book = Book::factory()->create(['status' => 'active', 'year' => now()->year]);
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
        
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['target' => 100], // minimal valid JSON
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        // Assert before
        $this->assertDatabaseCount('submission_periods', 0);

        // Act
        $this->artisan('app:sync-submission-periods')->assertSuccessful();

        // Assert after
        $this->assertDatabaseCount('submission_periods', 1);
        $this->assertDatabaseHas('submission_periods', [
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_open' => true,
        ]);
    }

    public function test_it_does_not_create_submission_periods_for_units_without_mappings()
    {
        // Arrange
        $book = Book::factory()->create(['status' => 'active', 'year' => now()->year]);
        $unitWithMapping = Unit::factory()->create();
        $unitWithoutMapping = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
        
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['target' => 100],
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unitWithMapping->id,
        ]);

        // Act
        $this->artisan('app:sync-submission-periods')->assertSuccessful();

        // Assert
        $this->assertDatabaseCount('submission_periods', 1);
        $this->assertDatabaseHas('submission_periods', [
            'unit_id' => $unitWithMapping->id,
        ]);
        $this->assertDatabaseMissing('submission_periods', [
            'unit_id' => $unitWithoutMapping->id,
        ]);
    }
}
