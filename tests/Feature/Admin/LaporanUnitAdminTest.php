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

class LaporanUnitAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Unit $unit;

    private IndicatorUnitMapping $mapping;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->unit = Unit::factory()->create(['name' => 'IGD', 'code' => 'IGD01']);

        $indicator = Indicator::create([
            'judul_indikator' => 'Kelengkapan RM',
            'layer' => 'unit',
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
            'is_active' => true,
        ]);

        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => [
                'judul_indikator' => $indicator->judul_indikator,
                'target_pencapaian' => 80.0,
                'target_type' => 'maximize',
            ],
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);

        Cache::flush();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    public function test_laporan_unit_admin_render_triwulan_tidak_tercapai_tidak_crash(): void
    {
        // Set up daily inputs that make it "Tidak Tercapai" (e.g. 50/100 = 50% < 80%)
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->admin->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 50,
            'denominator_value' => 100,
        ]);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 1) // TW1
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertSuccessful();
    }

    public function test_query_string_unit_membuka_rincian_laporan_unit(): void
    {
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->admin->id,
            'input_date' => '2026-11-10',
            'numerator_value' => 50,
            'denominator_value' => 100,
        ]);

        $query = http_build_query([
            'data' => [
                'unit_id' => $this->unit->id,
                'tampilan_periode' => 'bulanan',
                'dinamis' => 11,
                'tahun' => 2026,
            ],
        ]);

        $this->get('/admin/laporan-unit?'.$query)
            ->assertOk()
            ->assertSee('Kelengkapan RM');
    }

    public function test_laporan_membedakan_nol_dari_data_tanpa_pasien(): void
    {
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->admin->id,
            'input_date' => '2026-11-10',
            'numerator_value' => 0,
            'denominator_value' => 100,
        ]);

        $capaian = app(LaporanService::class)->getCapaianBulanan($this->mapping->id, 2026, 11);

        $this->assertSame(0.0, $capaian['capaian_persen']);
        $this->assertSame('0%', $capaian['capaian_label']);

        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->admin->id,
            'input_date' => '2026-10-11',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $kosong = app(LaporanService::class)->getCapaianBulanan($this->mapping->id, 2026, 10);

        $this->assertNull($kosong['capaian_persen']);
        $this->assertSame('-', $kosong['capaian_label']);
        $this->assertTrue($kosong['has_inputs']);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 10)
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertSee('0/0')
            ->assertSee('tidak ada pasien/kegiatan');
    }
}
