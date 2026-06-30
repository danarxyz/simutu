<?php

namespace Database\Factories;

use App\Models\SubmissionPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class RevisionRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'submission_period_id' => SubmissionPeriod::factory(),
            'user_id' => User::factory(),
            'reason' => fake()->sentence(),
            'status' => 'pending',
            'admin_note' => null,
        ];
    }
}
