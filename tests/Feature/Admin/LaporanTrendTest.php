<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\LaporanUnit;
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

class LaporanTrendTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Unit $unit;

    private Indicator $indicator;

    private IndicatorUnitMapping $mapping;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->unit = Unit::factory()->create(['name' => 'IGD', 'code' => 'IGD01']);

        $this->indicator = Indicator::create([
            'judul_indikator' => 'Kelengkapan RM',
            'layer' => 'unit',
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
            'is_active' => true,
        ]);

        $this->mapping = $this->mappingUntukTahun(2026);

        Cache::flush();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    private function mappingUntukTahun(int $tahun): IndicatorUnitMapping
    {
        $book = Book::create(['year' => $tahun, 'title' => 'Buku '.$tahun, 'status' => $tahun === 2026 ? 'active' : 'archived']);

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $this->indicator->id,
            'snapshot_data' => [
                'judul_indikator' => $this->indicator->judul_indikator,
                'target_pencapaian' => 80.0,
                'target_type' => 'maximize',
            ],
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);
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

    public function test_tren_membandingkan_tahun_ini_dengan_tahun_lalu(): void
    {
        $lalu = $this->mappingUntukTahun(2025);
        $this->isi($this->mapping, '2026-01-10', 50, 100);
        $this->isi($this->mapping, '2026-02-10', 90, 100);
        $this->isi($lalu, '2025-01-10', 40, 100);

        $tren = app(LaporanService::class)->trendIndikatorUnit($this->mapping->id, 2026);

        $this->assertTrue($tren['ada_tahun_lalu']);
        $this->assertSame(50.0, $tren['bulanan']['ini'][1]);
        $this->assertSame(90.0, $tren['bulanan']['ini'][2]);
        $this->assertNull($tren['bulanan']['ini'][3]);
        $this->assertSame(40.0, $tren['bulanan']['lalu'][1]);
        $this->assertSame(70.0, $tren['triwulan']['ini'][1]);
        $this->assertSame(40.0, $tren['triwulan']['lalu'][1]);
        $this->assertNull($tren['triwulan']['ini'][4]);
        $this->assertSame(80.0, $tren['target']);
    }

    public function test_tren_tanpa_buku_tahun_lalu_tidak_mengarang_data(): void
    {
        $this->isi($this->mapping, '2026-01-10', 50, 100);

        $tren = app(LaporanService::class)->trendIndikatorUnit($this->mapping->id, 2026);

        $this->assertFalse($tren['ada_tahun_lalu']);
        $this->assertSame([], array_filter($tren['bulanan']['lalu'], fn ($v) => $v !== null));
        $this->assertSame([], array_filter($tren['triwulan']['lalu'], fn ($v) => $v !== null));
    }

    public function test_halaman_laporan_unit_menampilkan_tren_dan_pilihan_indikator(): void
    {
        $this->isi($this->mapping, '2026-01-10', 50, 100);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertSee('Tren indikator')
            ->assertSee('Tren per triwulan')
            ->assertSee('Tahun ini dibanding tahun lalu')
            ->assertSee('Belum ada data 2025')
            ->assertSeeHtml('id="tren-indikator-pilih"')
            ->assertSeeHtml('aria-label="Grafik garis capaian Tren per triwulan.');
    }

    public function test_indikator_di_luar_tabel_tidak_bisa_dipilih_untuk_tren(): void
    {
        $unitLain = Unit::factory()->create(['name' => 'Radiologi', 'code' => 'RAD01']);
        $bookIndicator = BookIndicator::where('indicator_id', $this->indicator->id)->first();
        $milikLain = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unitLain->id,
        ]);
        $this->isi($this->mapping, '2026-01-10', 50, 100);

        $komponen = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit')
            ->set('trendMappingId', $milikLain->id);

        $this->assertSame($this->mapping->id, $komponen->instance()->trendSeries['mapping_id']);
    }
}
