<?php

namespace Tests\Unit\Calculations;

use App\Services\Calculations\RateCalculation;
use Illuminate\Support\Collection;
use Tests\TestCase;

class RateCalculationTest extends TestCase
{
    private RateCalculation $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new RateCalculation;
    }

    public function test_calculate_basic_rate(): void
    {
        $inputs = $this->makeInputs([
            [10, 100],
            [20, 100],
        ]);

        $result = $this->calc->calculate($inputs);

        $this->assertEquals(15.0, $result); // (30/200)*100
    }

    public function test_zero_zero_days_excluded_from_calculation(): void
    {
        $inputs = $this->makeInputs([
            [10, 100],
            [0, 0],  // tidak ada pasien — harus dikecualikan
            [20, 100],
        ]);

        $result = $this->calc->calculate($inputs);

        // Hanya baris D>0 yang dihitung: (10+20)/(100+100)*100 = 15
        $this->assertEquals(15.0, $result);
    }

    public function test_all_zero_zero_returns_zero(): void
    {
        $inputs = $this->makeInputs([
            [0, 0],
            [0, 0],
        ]);

        $result = $this->calc->calculate($inputs);

        $this->assertEquals(0.0, $result);
    }

    public function test_empty_collection_returns_zero(): void
    {
        $result = $this->calc->calculate(collect());

        $this->assertEquals(0.0, $result);
    }

    public function test_precision_rounded_to_two_decimals(): void
    {
        // 1/3 * 100 = 33.333... → dibulatkan ke 33.33
        $inputs = $this->makeInputs([[1, 3]]);

        $result = $this->calc->calculate($inputs);

        $this->assertEquals(33.33, $result);
    }

    public function test_perfect_score_returns_100(): void
    {
        $inputs = $this->makeInputs([[50, 50]]);

        $result = $this->calc->calculate($inputs);

        $this->assertEquals(100.0, $result);
    }

    public function test_maximize_achieved_when_result_gte_target(): void
    {
        $this->assertTrue($this->calc->isAchieved(90.0, 90.0, \App\Enums\TargetType::Maximize));
        $this->assertTrue($this->calc->isAchieved(95.0, 90.0, \App\Enums\TargetType::Maximize));
        $this->assertFalse($this->calc->isAchieved(89.99, 90.0, \App\Enums\TargetType::Maximize));
    }

    public function test_minimize_achieved_when_result_lte_target(): void
    {
        $this->assertTrue($this->calc->isAchieved(5.0, 10.0, \App\Enums\TargetType::Minimize));
        $this->assertTrue($this->calc->isAchieved(10.0, 10.0, \App\Enums\TargetType::Minimize));
        $this->assertFalse($this->calc->isAchieved(10.01, 10.0, \App\Enums\TargetType::Minimize));
    }

    public function test_multiple_days_aggregated_correctly(): void
    {
        // Simulasi bulan dengan beberapa hari terisi + beberapa hari libur (N=0,D=0)
        $inputs = $this->makeInputs([
            [9, 10],   // 90%
            [0, 0],    // libur
            [8, 10],   // 80%
            [0, 0],    // libur
            [10, 10],  // 100%
        ]);

        $result = $this->calc->calculate($inputs);

        // (9+8+10)/(10+10+10)*100 = 27/30*100 = 90
        $this->assertEquals(90.0, $result);
    }

    private function makeInputs(array $pairs): Collection
    {
        return collect($pairs)->map(fn ($pair) => (object) [
            'numerator_value' => $pair[0],
            'denominator_value' => $pair[1],
        ]);
    }
}
