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

class TargetTypeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();
        Cache::flush();
    }

    private function scaffoldWithInput(string $targetType, float $target, float $n, float $d): array
    {
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => $target,
            'target_type' => $targetType,
        ]);
        $book = Book::factory()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-06-10',
            'numerator_value' => $n,
            'denominator_value' => $d,
        ]);

        Cache::flush();

        return [$mapping, $indicator];
    }

    public function test_maximize_capaian_sama_dengan_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('maximize', 80.0, 80, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
        $this->assertEquals(80.0, $result['capaian_persen']);
    }

    public function test_maximize_capaian_di_atas_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('maximize', 80.0, 90, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
    }

    public function test_maximize_capaian_di_bawah_target_adalah_tidak_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('maximize', 80.0, 79, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tidak Tercapai', $result['status']);
    }

    public function test_minimize_capaian_sama_dengan_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('minimize', 5.0, 5, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
        $this->assertEquals(5.0, $result['capaian_persen']);
    }

    public function test_minimize_capaian_di_bawah_target_adalah_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('minimize', 5.0, 4, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tercapai', $result['status']);
    }

    public function test_minimize_capaian_di_atas_target_adalah_tidak_tercapai(): void
    {
        [$mapping] = $this->scaffoldWithInput('minimize', 5.0, 6, 100);
        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);
        $this->assertEquals('Tidak Tercapai', $result['status']);
    }

    public function test_status_pakai_target_type_dari_snapshot_bukan_live(): void
    {
        // Snapshot: minimize, target=5. Capaian=6 → Tidak Tercapai
        [$mapping, $indicator] = $this->scaffoldWithInput('minimize', 5.0, 6, 100);

        // Admin ganti ke maximize. Jika service pakai live: capaian=6 > 5 → Tercapai
        $indicator->update(['target_type' => 'maximize']);
        Cache::flush();

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 6);

        $this->assertEquals('Tidak Tercapai', $result['status'],
            'target_type dari snapshot (minimize) harus dipakai, bukan live indicator (maximize)'
        );
    }
}
