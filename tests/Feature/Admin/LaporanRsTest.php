<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\LaporanRS\LaporanImpRs;
use App\Filament\Admin\Pages\LaporanRS\LaporanImpUnit;
use App\Filament\Admin\Pages\LaporanRS\LaporanInm;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanRsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private User $manajemen;

    private User $unitOperator;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('pengisi_data_unit');
        $this->unitOperator->units()->attach(Unit::factory()->create());

        $this->book = Book::factory()->create(['year' => 2026, 'status' => 'active']);

        Cache::flush();
    }

    // -------------------------------------------------------------------------
    // Access control
    // -------------------------------------------------------------------------

    public function test_admin_dapat_akses_laporan_inm(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $this->assertTrue(LaporanInm::canAccess());
    }

    public function test_admin_dapat_akses_laporan_imp_rs(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $this->assertTrue(LaporanImpRs::canAccess());
    }

    public function test_admin_dapat_akses_laporan_imp_unit(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $this->assertTrue(LaporanImpUnit::canAccess());
    }

    public function test_manajemen_dapat_akses_laporan_rs(): void
    {
        $this->actingAs($this->manajemen);
        Filament::setCurrentPanel('admin');

        $this->assertTrue(LaporanInm::canAccess());
        $this->assertTrue(LaporanImpRs::canAccess());
        $this->assertTrue(LaporanImpUnit::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->unitOperator->canAccessPanel($panel));
    }

    // -------------------------------------------------------------------------
    // Page render
    // -------------------------------------------------------------------------

    public function test_laporan_inm_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(LaporanInm::class)->assertSuccessful();
    }

    public function test_laporan_imp_rs_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(LaporanImpRs::class)->assertSuccessful();
    }

    public function test_laporan_imp_unit_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(LaporanImpUnit::class)->assertSuccessful();
    }

    // -------------------------------------------------------------------------
    // Column generation
    // -------------------------------------------------------------------------

    public function test_bulanan_hasilkan_1_kolom(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 3)
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertCount(1, $component->get('columns'));
        $this->assertEquals(['Mar'], $component->get('columns'));
    }

    public function test_triwulan_hasilkan_3_kolom(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 2)
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertCount(3, $component->get('columns'));
        $this->assertEquals(['Apr', 'Mei', 'Jun'], $component->get('columns'));
    }

    public function test_semester_hasilkan_6_kolom(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'semester')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertCount(6, $component->get('columns'));
        $this->assertEquals(['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun'], $component->get('columns'));
    }

    public function test_tahunan_hasilkan_12_kolom(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertCount(12, $component->get('columns'));
    }

    public function test_tanpa_periode_tabledata_kosong(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', null)
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertEmpty($component->get('tableData'));
    }

    // -------------------------------------------------------------------------
    // Layer filtering
    // -------------------------------------------------------------------------

    public function test_laporan_inm_hanya_tampil_indikator_nasional(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $indNasional = Indicator::factory()->create(['layer' => 'nasional']);
        $indPrioritasRs = Indicator::factory()->create(['layer' => 'prioritas_rs']);

        BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indNasional->id,
            'snapshot_data' => $indNasional->toArray(),
        ]);
        BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indPrioritasRs->id,
            'snapshot_data' => $indPrioritasRs->toArray(),
        ]);

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertEquals($indNasional->judul_indikator, $tableData[0]['judul']);

        // Grafik tampil lebih dulu, tabel rinci di bawahnya.
        $component->assertSeeInOrder(['Grafik Komparasi Capaian RS', 'Belum Ada Data', 'Akumulasi RS']);

        // Batang capaian vs target selalu tampil (tanpa perlu membuka grafik), sebelum tabel.
        $component->assertSeeInOrder(['Belum Ada Data', 'Batang menunjukkan capaian akumulasi', $indNasional->judul_indikator, 'Akumulasi RS']);
        $component->assertSeeHtml('aria-label="Capaian akumulasi dibanding target per indikator"');
        $component->assertSeeHtml('aria-label="Jenis laporan"')
            ->assertSeeInOrder(['INM', 'IMP RS', 'IMP Unit', 'Per unit']);
    }

    public function test_laporan_imp_rs_hanya_tampil_indikator_prioritas_rs(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $indPrioritasRs = Indicator::factory()->create(['layer' => 'prioritas_rs']);
        $indNasional = Indicator::factory()->create(['layer' => 'nasional']);

        BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indPrioritasRs->id,
            'snapshot_data' => $indPrioritasRs->toArray(),
        ]);
        BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indNasional->id,
            'snapshot_data' => $indNasional->toArray(),
        ]);

        $component = Livewire::test(LaporanImpRs::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertEquals($indPrioritasRs->judul_indikator, $tableData[0]['judul']);
    }

    public function test_laporan_imp_unit_hanya_tampil_indikator_prioritas_unit(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $indPrioritasUnit = Indicator::factory()->create(['layer' => 'prioritas_unit']);
        $indNasional = Indicator::factory()->create(['layer' => 'nasional']);

        BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indPrioritasUnit->id,
            'snapshot_data' => $indPrioritasUnit->toArray(),
        ]);
        BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indNasional->id,
            'snapshot_data' => $indNasional->toArray(),
        ]);

        $component = Livewire::test(LaporanImpUnit::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertEquals($indPrioritasUnit->judul_indikator, $tableData[0]['judul']);
    }

    // -------------------------------------------------------------------------
    // RS-level aggregation across multiple units
    // -------------------------------------------------------------------------

    public function test_agregasi_rs_adalah_sum_n_dibagi_sum_d_bukan_rata_rata_persen(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $indicator = Indicator::factory()->create([
            'layer' => 'nasional',
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $unitA = Unit::factory()->create();
        $unitB = Unit::factory()->create();
        $mappingA = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unitA->id]);
        $mappingB = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unitB->id]);

        $user = User::factory()->create();

        // Unit A Jan: N=10, D=20 → 50%
        DailyInput::create([
            'mapping_id' => $mappingA->id,
            'entered_by' => $user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 10,
            'denominator_value' => 20,
        ]);

        // Unit B Jan: N=30, D=40 → 75%
        DailyInput::create([
            'mapping_id' => $mappingB->id,
            'entered_by' => $user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 30,
            'denominator_value' => 40,
        ]);

        Cache::flush();

        // RS akumulasi = (10+30)/(20+40)*100 = 66.67, BUKAN (50+75)/2 = 62.5
        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);

        $row = $tableData[0];
        $this->assertEquals(40, $row['total_n']);
        $this->assertEquals(60, $row['total_d']);
        $this->assertEqualsWithDelta(66.67, $row['akumulasi_capaian'], 0.01,
            'Akumulasi RS harus 40/60*100=66.67, bukan rata-rata persen 62.5'
        );
    }

    // -------------------------------------------------------------------------
    // Target type — RS akumulasi status
    // -------------------------------------------------------------------------

    public function test_maximize_akumulasi_rs_tercapai_jika_gte_target(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $row = $this->scaffoldAndSubmit('nasional', 'maximize', 80.0, 80, 100);

        $this->assertEquals('Tercapai', $row['akumulasi_status']);
    }

    public function test_maximize_akumulasi_rs_tidak_tercapai_jika_lt_target(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $row = $this->scaffoldAndSubmit('nasional', 'maximize', 80.0, 79, 100);

        $this->assertEquals('Tidak Tercapai', $row['akumulasi_status']);
    }

    public function test_minimize_akumulasi_rs_tercapai_jika_lte_target(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $row = $this->scaffoldAndSubmit('nasional', 'minimize', 10.0, 8, 100);

        $this->assertEquals('Tercapai', $row['akumulasi_status']);
    }

    public function test_minimize_akumulasi_rs_tidak_tercapai_jika_gt_target(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $row = $this->scaffoldAndSubmit('nasional', 'minimize', 10.0, 15, 100);

        $this->assertEquals('Tidak Tercapai', $row['akumulasi_status']);
    }

    // -------------------------------------------------------------------------
    // D=0 exclusion
    // -------------------------------------------------------------------------

    public function test_akumulasi_null_jika_semua_denominator_zero(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $indicator = Indicator::factory()->create(['layer' => 'nasional', 'target_type' => 'maximize']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $unit = Unit::factory()->create();
        $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);
        $user = User::factory()->create();

        // N=0, D=0 — no activity day
        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        Cache::flush();

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertNull($tableData[0]['akumulasi_capaian']);
        $this->assertNull($tableData[0]['akumulasi_status']);
    }

    public function test_bulan_tanpa_data_capaian_persen_null(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $indicator = Indicator::factory()->create(['layer' => 'nasional', 'target_type' => 'maximize']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $unit = Unit::factory()->create();
        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);

        // Tidak ada daily input sama sekali

        Cache::flush();

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 3)
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertNull($tableData[0]['data_bulanan'][3]['capaian_persen']);
        $this->assertNull($tableData[0]['data_bulanan'][3]['status']);
    }

    // -------------------------------------------------------------------------
    // filtersDirty flag
    // -------------------------------------------------------------------------

    public function test_filtersdirty_false_setelah_submit(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertFalse($component->get('filtersDirty'));
    }

    public function test_filtersdirty_true_saat_filter_berubah(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        $component = Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        // Ubah filter setelah submit
        $component->set('data.tahun', 2025);
        $this->assertTrue($component->get('filtersDirty'));
    }

    public function test_laporan_membuka_periode_default_dan_siap_diperbarui(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(LaporanInm::class)
            ->assertSet('data.tampilan_periode', 'bulanan')
            ->assertSee('Perbarui');
    }

    public function test_tombol_tampilkan_menjadi_perbarui_setelah_submit(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertSee('Perbarui');
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    private function scaffoldAndSubmit(
        string $layer,
        string $targetType,
        float $target,
        float $n,
        float $d
    ): array {
        $indicator = Indicator::factory()->create([
            'layer' => $layer,
            'target_pencapaian' => $target,
            'target_type' => $targetType,
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $unit = Unit::factory()->create();
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
        $user = User::factory()->create();

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $user->id,
            'input_date' => '2026-06-10',
            'numerator_value' => $n,
            'denominator_value' => $d,
        ]);

        Cache::flush();

        $page = match ($layer) {
            'nasional' => LaporanInm::class,
            'prioritas_rs' => LaporanImpRs::class,
            default => LaporanImpUnit::class,
        };

        $component = Livewire::test($page)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 6)
            ->set('data.tahun', 2026)
            ->call('submit');

        return $component->get('tableData')[0];
    }
}
