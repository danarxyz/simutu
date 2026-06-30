<?php

namespace Database\Factories;

use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaNotificationRuleFactory extends Factory
{
    protected $model = WaNotificationRule::class;

    public function definition(): array
    {
        return [
            'wa_template_id' => WaTemplate::factory(),
            'recipients'     => ['type' => 'pic'],
            'timing'         => null,
            'conditions'     => null,
            'is_active'      => true,
        ];
    }

    public function withTiming(int $offsetDays, string $time = '08:00'): static
    {
        return $this->state(['timing' => ['offset_days' => $offsetDays, 'time' => $time]]);
    }

    public function onlyIncomplete(): static
    {
        return $this->state(['conditions' => ['only_incomplete' => true]]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
