<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\LaporanRS\LaporanInm;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanRsTrendTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Indicator $indicator;

    private Unit $unitA;

    private Unit $unitB;

    /** @var array<int, IndicatorUnitMapping> */
    private array $mapping2026 = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->unitA = Unit::factory()->create(['name' => 'IGD', 'code' => 'IGD01']);
        $this->unitB = Unit::factory()->create(['name' => 'Radiologi', 'code' => 'RAD01']);

        $this->indicator = Indicator::create([
            'judul_indikator' => 'Kepatuhan identifikasi pasien',
            'layer' => 'nasional',
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
            'is_active' => true,
        ]);

        $this->mapping2026 = $this->petakan(2026);

        Cache::flush();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    /**
     * @return array<int, IndicatorUnitMapping> indeks 0 = unit A, 1 = unit B
     */
    private function petakan(int $tahun): array
    {
        $book = Book::create(['year' => $tahun, 'title' => 'Buku '.$tahun, 'status' => $tahun === 2026 ? 'active' : 'archived']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $this->indicator->id,
            'snapshot_data' => [
                'judul_indikator' => $this->indicator->judul_indikator,
                'layer' => 'nasional',
                'target_pencapaian' => 80.0,
                'target_type' => 'maximize',
            ],
        ]);

        return [
            IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $this->unitA->id]),
            IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $this->unitB->id]),
        ];
    }

    private function isi(IndicatorUnitMapping $mapping, string $tanggal, int $n, int $d): void
    {
        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->admin->id,
            'input_date' => $tanggal,
            'numerator_value' => $n,
            'denominator_value' => $d,
        ]);
    }

    public function test_tren_rs_menggabungkan_semua_unit_dan_membandingkan_tahun_lalu(): void
    {
        $lalu = $this->petakan(2025);
        $this->isi($this->mapping2026[0], '2026-01-10', 50, 100);
        $this->isi($this->mapping2026[1], '2026-01-12', 30, 100);
        $this->isi($lalu[0], '2025-01-10', 60, 100);

        $tren = app(LaporanService::class)->trendIndikatorRs($this->indicator->id, 2026);

        $this->assertTrue($tren['ada_tahun_lalu']);
        // (50 + 30) / (100 + 100): gabungan unit, bukan rata-rata persen unit.
        $this->assertSame(40.0, $tren['bulanan']['ini'][1]);
        $this->assertNull($tren['bulanan']['ini'][2]);
        $this->assertSame(40.0, $tren['triwulan']['ini'][1]);
        $this->assertSame(60.0, $tren['bulanan']['lalu'][1]);
        $this->assertSame(80.0, $tren['target']);
    }

    public function test_tren_rs_tanpa_buku_tahun_lalu_tidak_mengarang_data(): void
    {
        $this->isi($this->mapping2026[0], '2026-01-10', 50, 100);

        $tren = app(LaporanService::class)->trendIndikatorRs($this->indicator->id, 2026);

        $this->assertFalse($tren['ada_tahun_lalu']);
        $this->assertSame([], array_filter($tren['bulanan']['lalu'], fn ($v) => $v !== null));
    }

    public function test_halaman_laporan_inm_menampilkan_tren(): void
    {
        $this->isi($this->mapping2026[0], '2026-01-10', 50, 100);

        Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertSee('Tren indikator')
            ->assertSee('Tren per triwulan')
            ->assertSee('Kepatuhan identifikasi pasien')
            ->assertSeeHtml('id="tren-indikator-pilih"');
    }

    public function test_indikator_lain_layer_tidak_bisa_dipilih_untuk_tren(): void
    {
        $lain = Indicator::create([
            'judul_indikator' => 'Indikator prioritas RS',
            'layer' => 'prioritas_rs',
            'target_pencapaian' => 90.0,
            'target_type' => 'maximize',
            'is_active' => true,
        ]);
        $book = Book::where('year', 2026)->first();
        BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $lain->id,
            'snapshot_data' => ['judul_indikator' => $lain->judul_indikator, 'layer' => 'prioritas_rs', 'target_pencapaian' => 90.0, 'target_type' => 'maximize'],
        ]);
        $this->isi($this->mapping2026[0], '2026-01-10', 50, 100);

        $komponen = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit')
            ->set('trendMappingId', $lain->id);

        $this->assertSame($this->indicator->id, $komponen->instance()->trendSeries['mapping_id']);
    }
}
