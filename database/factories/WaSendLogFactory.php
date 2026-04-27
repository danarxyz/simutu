<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaSendLogFactory extends Factory
{
    protected $model = WaSendLog::class;

    public function definition(): array
    {
        return [
            'wa_notification_rule_id' => WaNotificationRule::factory(),
            'unit_id'                 => Unit::factory(),
            'recipient_phone'         => '628' . fake()->numerify('#########'),
            'recipient_name'          => fake()->name(),
            'message_sent'            => fake()->paragraph(),
            'status'                  => 'sent',
            'error_message'           => null,
            'sent_at'                 => now(),
        ];
    }

    public function failed(string $error = 'API error'): static
    {
        return $this->state(['status' => 'failed', 'error_message' => $error, 'sent_at' => null]);
    }
}
