<?php

namespace Tests\Feature\Services;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use Database\Seeders\RolesAndPermissionsSeeder;
use App\Models\Unit;
use App\Services\LaporanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaporanServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_incomplete_days_count_returns_missing_days(): void
    {
        $unit = Unit::factory()->create();
        $book = Book::factory()->create(['year' => 2026]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        $user = \App\Models\User::factory()->create();
        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $user->id,
            'input_date'        => '2026-05-01',
            'numerator_value'   => 1,
            'denominator_value' => 1,
        ]);

        $count = app(LaporanService::class)->getIncompleteDaysCount($unit, 2026, 5);

        $this->assertEquals(30, $count); // 31 days - 1 filled = 30 missing
    }

    public function test_get_incomplete_days_count_returns_zero_when_no_mappings(): void
    {
        $unit = Unit::factory()->create();

        $count = app(LaporanService::class)->getIncompleteDaysCount($unit, 2026, 5);

        $this->assertEquals(0, $count);
    }
}
