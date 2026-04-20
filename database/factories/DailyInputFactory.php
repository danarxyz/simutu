<?php

namespace Database\Factories;

use App\Models\IndicatorUnitMapping;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DailyInputFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mapping_id'        => IndicatorUnitMapping::factory(),
            'entered_by'        => User::factory(),
            'input_date'        => now()->subDays(rand(1, 28)),
            'numerator_value'   => 8,
            'denominator_value' => 10,
            'notes'             => null,
        ];
    }

    public function noActivity(): static
    {
        return $this->state(['numerator_value' => 0, 'denominator_value' => 0]);
    }
}
