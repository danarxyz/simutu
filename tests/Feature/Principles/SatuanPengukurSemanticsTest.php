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

/**
 * Indikator yang hasil akhirnya berupa jumlah kejadian atau jumlah hari tidak
 * boleh dipersentasekan. Angka kejadian tertusuk jarum "3" berarti tiga insiden,
 * bukan tiga persen, dan tanpa aturan ini laporan unit salah baca.
 */
class SatuanPengukurSemanticsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;

    private User $user;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();
        $this->unit = Unit::factory()->create();

        Cache::flush();
    }

    private function makeMapping(string $satuan, float $target, string $targetType = 'minimize'): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create([
            'satuan_pengukur' => $satuan,
            'target_pencapaian' => $target,
            'target_type' => $targetType,
        ]);
        $book = Book::factory()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->fresh()->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);
    }

    private function input(int $mappingId, string $date, float $n, ?float $d): void
    {
        DailyInput::create([
            'mapping_id' => $mappingId,
            'entered_by' => $this->user->id,
            'input_date' => $date,
            'numerator_value' => $n,
            'denominator_value' => $d,
        ]);
    }

    public function test_jumlah_kejadian_dijumlahkan_bukan_dipersentasekan(): void
    {
        $mapping = $this->makeMapping('jumlah_kejadian', 0);

        $this->input($mapping->id, '2026-03-02', 2, null);
        $this->input($mapping->id, '2026-03-03', 0, null);
        $this->input($mapping->id, '2026-03-04', 1, null);

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 3);

        $this->assertSame(3.0, $result['capaian_persen']);
        $this->assertSame('3 kejadian', $result['capaian_label']);
        $this->assertSame('Tidak Tercapai', $result['status']);
    }

    public function test_jumlah_kejadian_nol_adalah_hasil_sah(): void
    {
        $mapping = $this->makeMapping('jumlah_kejadian', 0);

        $this->input($mapping->id, '2026-03-02', 0, null);

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 3);

        $this->assertSame(0.0, $result['capaian_persen'], 'nol kejadian bukan "tidak ada data"');
        $this->assertSame('0 kejadian', $result['capaian_label']);
        $this->assertSame('Tercapai', $result['status']);
    }

    public function test_agregat_triwulan_indikator_hitungan_dijumlahkan(): void
    {
        $mapping = $this->makeMapping('jumlah_kejadian', 0);

        $this->input($mapping->id, '2026-01-10', 2, null);
        $this->input($mapping->id, '2026-02-10', 1, null);

        $result = $this->service->getAgregatTriwulan($mapping->id, 2026, 1);

        $this->assertSame(3.0, $result['capaian_persen'], 'triwulan indikator hitungan = jumlah, bukan rata-rata');
        $this->assertSame('3 kejadian', $result['capaian_label']);
    }

    public function test_jumlah_hari_memakai_satuan_hari(): void
    {
        $mapping = $this->makeMapping('jumlah_hari', 30);

        $this->input($mapping->id, '2026-03-02', 28, null);

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 3);

        $this->assertSame('28 hari', $result['capaian_label']);
        $this->assertSame('Tercapai', $result['status']);
    }

    public function test_persentase_tetap_memakai_rasio_dan_mengecualikan_n0_d0(): void
    {
        $mapping = $this->makeMapping('persentase', 80, 'maximize');

        $this->input($mapping->id, '2026-03-02', 9, 10);
        $this->input($mapping->id, '2026-03-03', 0, 0);

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 3);

        $this->assertSame(90.0, $result['capaian_persen']);
        $this->assertSame('90%', $result['capaian_label']);
    }

    public function test_baris_hitungan_boleh_disimpan_tanpa_penyebut(): void
    {
        $mapping = $this->makeMapping('jumlah_kejadian', 0);

        $this->input($mapping->id, '2026-03-02', 5, null);

        $row = DailyInput::withoutGlobalScopes()->where('mapping_id', $mapping->id)->sole();

        $this->assertNull($row->denominator_value);
        $this->assertSame(5.0, $row->result, 'result indikator hitungan = numerator apa adanya');
    }

    public function test_matriks_harian_indikator_hitungan_tidak_menandai_nol_sebagai_tidak_ada_pasien(): void
    {
        $mapping = $this->makeMapping('jumlah_kejadian', 0);

        $this->input($mapping->id, '2026-03-02', 0, null);

        $matrix = $this->service->getDailyMatrix($this->unit->id, 2026, 3);
        $row = collect($matrix['rows'])->firstWhere('mapping_id', $mapping->id);

        $this->assertNotNull($row);
        $this->assertTrue($row['is_absolute']);
        $this->assertSame('≤ 0 kejadian', $row['target_label']);
        $this->assertFalse($row['days'][2]['no_patient']);
        $this->assertSame('0 kejadian', $row['days'][2]['capaian_label']);
    }
}
