<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubmissionPeriodFactory extends Factory
{
    public function definition(): array
    {
        return [
            'book_id' => Book::factory(),
            'unit_id' => Unit::factory(),
            'period_month' => fake()->numberBetween(1, 12),
            'period_year' => now()->year,
            'is_open' => true,
            'opened_at' => null,
            'locked_at' => null,
            'opened_by' => null,
            'open_reason' => null,
        ];
    }
}
