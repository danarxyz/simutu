<?php

namespace Tests\Unit\Calculations;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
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
        $this->assertTrue($this->calc->isAchieved(90.0, 90.0, TargetType::Maximize));
        $this->assertTrue($this->calc->isAchieved(95.0, 90.0, TargetType::Maximize));
        $this->assertFalse($this->calc->isAchieved(89.99, 90.0, TargetType::Maximize));
    }

    public function test_minimize_achieved_when_result_lte_target(): void
    {
        $this->assertTrue($this->calc->isAchieved(5.0, 10.0, TargetType::Minimize));
        $this->assertTrue($this->calc->isAchieved(10.0, 10.0, TargetType::Minimize));
        $this->assertFalse($this->calc->isAchieved(10.01, 10.0, TargetType::Minimize));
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

    public function test_count_indicator_sums_numerator_without_denominator(): void
    {
        // Angka kejadian: hasil akhirnya jumlah, bukan persentase. Baris tanpa
        // penyebut tetap ikut dihitung dan nilai 0 adalah hasil yang sah.
        $inputs = $this->makeInputs([
            [2, null],
            [0, null],
            [1, null],
        ]);

        $result = $this->calc->calculate($inputs, SatuanPengukur::JumlahKejadian);

        $this->assertEquals(3.0, $result);
    }

    public function test_count_indicator_all_zero_returns_zero_not_null(): void
    {
        $inputs = $this->makeInputs([[0, null], [0, null]]);

        $this->assertEquals(0.0, $this->calc->calculate($inputs, SatuanPengukur::JumlahKejadian));
    }

    public function test_permil_multiplies_by_thousand(): void
    {
        $inputs = $this->makeInputs([[2, 1000]]);

        $this->assertEquals(2.0, $this->calc->calculate($inputs, SatuanPengukur::Permil));
    }

    public function test_rasio_has_no_multiplier(): void
    {
        $inputs = $this->makeInputs([[30, 10]]);

        $this->assertEquals(3.0, $this->calc->calculate($inputs, SatuanPengukur::Rasio));
    }

    public function test_satuan_formats_result_with_its_own_suffix(): void
    {
        $this->assertSame('3 kejadian', SatuanPengukur::JumlahKejadian->format(3.0));
        $this->assertSame('30 hari', SatuanPengukur::JumlahHari->format(30.0));
        $this->assertSame('15%', SatuanPengukur::Persentase->format(15.0));
        $this->assertSame('0%', SatuanPengukur::Persentase->format(0.0));
        $this->assertSame('0‰', SatuanPengukur::Permil->format(0.0));
        $this->assertSame('-', SatuanPengukur::Persentase->format(null));
    }

    public function test_count_indicator_target_label_uses_count_suffix(): void
    {
        $this->assertSame(
            '≤ 0 kejadian',
            SatuanPengukur::JumlahKejadian->targetLabel(0.0, TargetType::Minimize),
        );
    }

    public function test_count_indicator_has_no_target_ceiling(): void
    {
        $this->assertNull(SatuanPengukur::JumlahKejadian->maxTarget());
        $this->assertSame(100.0, SatuanPengukur::Persentase->maxTarget());
    }

    private function makeInputs(array $pairs): Collection
    {
        return collect($pairs)->map(fn ($pair) => (object) [
            'numerator_value' => $pair[0],
            'denominator_value' => $pair[1],
        ]);
    }
}
