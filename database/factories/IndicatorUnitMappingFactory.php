<?php
namespace Database\Factories;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

class IndicatorUnitMappingFactory extends Factory
{
    protected $model = IndicatorUnitMapping::class;

    public function definition(): array
    {
        $book      = Book::factory()->create();
        $indicator = Indicator::factory()->create();

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return [
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => Unit::factory(),
        ];
    }
}
