<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use Illuminate\Database\Eloquent\Factories\Factory;

class BookIndicatorFactory extends Factory
{
    protected $model = BookIndicator::class;

    public function definition(): array
    {
        $indicator = Indicator::factory()->create();

        return [
            'book_id'       => Book::factory(),
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ];
    }
}
