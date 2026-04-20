<?php

namespace Tests\Unit\Services;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LaporanServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private LaporanService $service;
    private IndicatorUnitMapping $mapping;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new LaporanService(new RateCalculation());

        $this->user = User::factory()->create();

        $unit      = Unit::create(['name' => 'IGD', 'code' => 'IGD01']);
        $indicator = Indicator::create([
            'judul_indikator'   => 'Kelengkapan Rekam Medis',
            'layer'             => 'unit',
            'target_pencapaian' => 80.00,
            'target_type'       => 'maximize',
            'is_active'         => true,
        ]);
        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => [
                'judul_indikator'   => $indicator->judul_indikator,
                'target_pencapaian' => 80.00,
                'target_type'       => 'maximize',
            ],
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        Cache::flush();
    }

    // ─── RateCalculation (pure unit, no DB) ───────────────────────────────────

    public function test_rate_calculation_hitung_capaian_dengan_benar(): void
    {
        $calc   = new RateCalculation();
        $inputs = collect([
            (object) ['numerator_value' => 10, 'denominator_value' => 20],
            (object) ['numerator_value' => 5, 'denominator_value' => 20],
        ]);

        $this->assertEquals(37.5, $calc->calculate($inputs));
    }

    public function test_rate_calculation_return_zero_jika_semua_d_nol(): void
    {
        $calc   = new RateCalculation();
        $inputs = collect([
            (object) ['numerator_value' => 0, 'denominator_value' => 0],
        ]);

        $this->assertEquals(0.0, $calc->calculate($inputs));
    }

    public function test_is_achieved_maximize(): void
    {
        $calc = new RateCalculation();

        $this->assertTrue($calc->isAchieved(80.0, 80.0, 'maximize'));
        $this->assertTrue($calc->isAchieved(90.0, 80.0, 'maximize'));
        $this->assertFalse($calc->isAchieved(79.9, 80.0, 'maximize'));
    }

    public function test_is_achieved_minimize(): void
    {
        $calc = new RateCalculation();

        $this->assertTrue($calc->isAchieved(5.0, 5.0, 'minimize'));
        $this->assertTrue($calc->isAchieved(4.9, 5.0, 'minimize'));
        $this->assertFalse($calc->isAchieved(5.1, 5.0, 'minimize'));
    }

    // ─── LaporanService::getCapaianBulanan ───────────────────────────────────

    public function test_get_capaian_bulanan_hitung_rate_dengan_benar(): void
    {
        // N=10+5=15, D=20+20=40 → 37.5%
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-05',
            'numerator_value'   => 10,
            'denominator_value' => 20,
        ]);
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-06',
            'numerator_value'   => 5,
            'denominator_value' => 20,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        $this->assertEquals(15.0, $result['total_n']);
        $this->assertEquals(40.0, $result['total_d']);
        $this->assertEquals(37.5, $result['capaian_persen']);
        $this->assertEquals('Tidak Tercapai', $result['status']); // target=80, maximize
    }

    public function test_get_capaian_bulanan_n_nol_d_nol_dikecualikan(): void
    {
        // ADR-011: N=0, D=0 tidak ikut kalkulasi
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-05',
            'numerator_value'   => 10,
            'denominator_value' => 20,
        ]);
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-06',
            'numerator_value'   => 0,
            'denominator_value' => 0,  // hari tanpa pasien — dikecualikan
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        // Hanya hari pertama dihitung: 10/20 = 50%
        $this->assertEquals(10.0, $result['total_n']);
        $this->assertEquals(20.0, $result['total_d']);
        $this->assertEquals(50.0, $result['capaian_persen']);
        $this->assertEquals('Tidak Tercapai', $result['status']);
    }

    public function test_get_capaian_bulanan_tanpa_data_return_null(): void
    {
        // Tidak ada input sama sekali bulan Januari 2026
        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        $this->assertNull($result['capaian_persen']);
        $this->assertNull($result['status']);
        $this->assertEquals(0.0, $result['total_n']);
        $this->assertEquals(0.0, $result['total_d']);
    }

    public function test_get_capaian_bulanan_tercapai_maximize(): void
    {
        // 84/100 = 84% >= 80% target → Tercapai
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-05',
            'numerator_value'   => 84,
            'denominator_value' => 100,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        $this->assertEquals(84.0, $result['capaian_persen']);
        $this->assertEquals('Tercapai', $result['status']);
    }

    public function test_get_capaian_bulanan_tercapai_minimize(): void
    {
        // Buat indicator dengan target minimize
        $unit      = Unit::create(['name' => 'Lab', 'code' => 'LAB01']);
        $indicator = Indicator::create([
            'judul_indikator'   => 'Angka Infeksi',
            'layer'             => 'unit',
            'target_pencapaian' => 5.00,
            'target_type'       => 'minimize',
            'is_active'         => true,
        ]);
        $book          = Book::create(['year' => 2025, 'title' => 'Buku 2025', 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => ['target_pencapaian' => 5.00, 'target_type' => 'minimize'],
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        // 3/100 = 3% <= 5% target minimize → Tercapai
        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2025-03-05',
            'numerator_value'   => 3,
            'denominator_value' => 100,
        ]);

        $result = $this->service->getCapaianBulanan($mapping->id, 2025, 3);

        $this->assertEquals(3.0, $result['capaian_persen']);
        $this->assertEquals('Tercapai', $result['status']);
    }

    public function test_get_capaian_bulanan_presisi_dua_desimal(): void
    {
        // 1/3 = 33.3333... → rounded to 33.33
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-05',
            'numerator_value'   => 1,
            'denominator_value' => 3,
        ]);

        $result = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        $this->assertEquals(33.33, $result['capaian_persen']);
    }

    public function test_get_capaian_bulanan_cached_setelah_panggilan_pertama(): void
    {
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-05',
            'numerator_value'   => 80,
            'denominator_value' => 100,
        ]);

        $result1 = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        // Hapus data DB langsung — kalau cache bekerja, hasil tetap sama
        DailyInput::query()->delete();

        $result2 = $this->service->getCapaianBulanan($this->mapping->id, 2026, 1);

        $this->assertEquals($result1, $result2);
    }

    // ─── LaporanService::getAgregatTriwulan ──────────────────────────────────

    public function test_get_agregat_triwulan_rata_rata_tiga_bulan(): void
    {
        // Q1 = Jan-Mar. Jan=50%, Feb=60%, Mar=70% → avg=60%
        foreach ([
            ['2026-01-05', 50, 100],
            ['2026-02-05', 60, 100],
            ['2026-03-05', 70, 100],
        ] as [$tanggal, $n, $d]) {
            DailyInput::create([
                'mapping_id'        => $this->mapping->id,
                'entered_by'        => $this->user->id,
                'input_date'        => $tanggal,
                'numerator_value'   => $n,
                'denominator_value' => $d,
            ]);
        }

        $result = $this->service->getAgregatTriwulan($this->mapping->id, 2026, 1);

        $this->assertEquals(60.0, $result['capaian_persen']);
        $this->assertEquals(3, $result['bulan_dengan_data']);
        $this->assertEquals('Tidak Tercapai', $result['status']); // 60 < 80
    }

    public function test_get_agregat_triwulan_partial_bulan(): void
    {
        // Hanya Januari ada data (Q1), Februari dan Maret kosong
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->user->id,
            'input_date'        => '2026-01-05',
            'numerator_value'   => 90,
            'denominator_value' => 100,
        ]);

        $result = $this->service->getAgregatTriwulan($this->mapping->id, 2026, 1);

        $this->assertEquals(90.0, $result['capaian_persen']);
        $this->assertEquals(1, $result['bulan_dengan_data']);
        $this->assertEquals('Tercapai', $result['status']); // 90 >= 80
    }

    public function test_get_agregat_triwulan_tanpa_data_return_null(): void
    {
        $result = $this->service->getAgregatTriwulan($this->mapping->id, 2026, 1);

        $this->assertNull($result['capaian_persen']);
        $this->assertNull($result['status']);
        $this->assertEquals(0, $result['bulan_dengan_data']);
    }

    public function test_get_agregat_triwulan_q4_bulan_okt_des(): void
    {
        // Q4 = Okt-Des → bulan 10, 11, 12
        foreach ([
            ['2026-10-05', 80, 100],
            ['2026-11-05', 80, 100],
            ['2026-12-05', 80, 100],
        ] as [$tanggal, $n, $d]) {
            DailyInput::create([
                'mapping_id'        => $this->mapping->id,
                'entered_by'        => $this->user->id,
                'input_date'        => $tanggal,
                'numerator_value'   => $n,
                'denominator_value' => $d,
            ]);
        }

        $result = $this->service->getAgregatTriwulan($this->mapping->id, 2026, 4);

        $this->assertEquals(80.0, $result['capaian_persen']);
        $this->assertEquals(3, $result['bulan_dengan_data']);
        $this->assertEquals('Tercapai', $result['status']);
    }
}
