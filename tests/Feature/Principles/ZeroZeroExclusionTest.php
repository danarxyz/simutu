<?php

namespace Tests\Feature\Principles;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ZeroZeroExclusionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;

    private IndicatorUnitMapping $mapping;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();

        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
        ]);
        $book = Book::factory()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        Cache::flush();
    }

    public function test_hanya_n0_d0_menghasilkan_empty_result(): void
    {
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-05',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 3);

        $this->assertNull($result['capaian_persen'], 'N=0 D=0 harus menghasilkan capaian_persen null');
        $this->assertNull($result['status'], 'N=0 D=0 harus menghasilkan status null');
    }

    public function test_campuran_valid_dan_n0d0_hanya_hitung_baris_valid(): void
    {
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-05',
            'numerator_value' => 10,
            'denominator_value' => 20,
        ]);
        // Hari tanpa pasien — tidak ikut kalkulasi (ADR-011)
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-06',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 3);

        $this->assertEquals(50.0, $result['capaian_persen']);
        $this->assertEquals(10.0, $result['total_n']);
        $this->assertEquals(20.0, $result['total_d']);
    }

    public function test_multi_hari_valid_dihitung_benar_tanpa_hari_n0d0(): void
    {
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-05',
            'numerator_value' => 5,
            'denominator_value' => 20,
        ]);
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-03-06',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 3);

        $this->assertEquals(25.0, $result['capaian_persen']);
        $this->assertEquals(5.0, $result['total_n']);
        $this->assertEquals(20.0, $result['total_d']);
    }

    public function test_bulan_tanpa_input_apapun_menghasilkan_empty_result(): void
    {
        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 4);

        $this->assertNull($result['capaian_persen']);
        $this->assertNull($result['status']);
        $this->assertEquals(0.0, $result['total_n']);
        $this->assertEquals(0.0, $result['total_d']);
    }
}
