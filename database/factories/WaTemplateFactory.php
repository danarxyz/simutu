<?php

namespace Database\Factories;

use App\Enums\WaEventType;
use App\Models\WaTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaTemplateFactory extends Factory
{
    protected $model = WaTemplate::class;

    public function definition(): array
    {
        $eventType = fake()->randomElement(WaEventType::cases());

        return [
            'event_type'     => $eventType,
            'name'           => fake()->sentence(3),
            'body'           => 'Halo {{unit_name}}, reminder pengisian data bulan {{month_year}}.',
            'available_vars' => $eventType->availableVars(),
            'is_active'      => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function forEvent(WaEventType $event): static
    {
        return $this->state([
            'event_type'     => $event,
            'available_vars' => $event->availableVars(),
        ]);
    }
}
