<?php
namespace Database\Factories;

use App\Models\Indicator;
use Illuminate\Database\Eloquent\Factories\Factory;

class IndicatorFactory extends Factory
{
    protected $model = Indicator::class;

    public function definition(): array
    {
        return [
            'judul_indikator'            => fake()->sentence(4),
            'definisi_operasional'       => fake()->paragraph(),
            'layer'                      => fake()->randomElement(['nasional', 'prioritas_rs', 'prioritas_unit', 'unit']),
            'numerator'                  => 'Jumlah pasien yang teridentifikasi',
            'denominator'               => 'Total pasien dalam periode',
            'target_pencapaian'          => fake()->randomFloat(2, 60, 100),
            'target_type'               => 'maximize',
            'is_active'                 => true,
            'draft_data'                => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(['is_active' => false, 'draft_data' => ['step' => 1]]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false])
            ->afterCreating(fn (Indicator $indicator) => $indicator->delete());
    }
}
