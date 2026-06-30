<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->lexify('user_??????????'),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= 'password',
            'phone_number' => '628' . fake()->numerify('#########'),
            'signature_path' => 'signatures/dummy.png',
            'nip' => fake()->unique()->numerify('########'),
            'auth_provider' => 'local',
            'is_active' => true,
            'wa_confirmed_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function softLocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'lock_type'             => 'soft',
            'locked_at'             => now(),
            'lock_expires_at'       => now()->addMinutes(10),
            'failed_login_attempts' => 6,
            'soft_lock_count'       => 1,
        ]);
    }

    public function passwordChangeRequired(): static
    {
        return $this->state(fn (array $attributes) => [
            'password_change_required' => true,
            'temp_password_set_at'     => now(),
            'temp_password_expires_at' => now()->addDays(30),
        ]);
    }
}
