<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\LaporanUnit;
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

class LaporanUnitSubmitTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;
    private User $manager;
    private IndicatorUnitMapping $mapping;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit    = Unit::factory()->create(['name' => 'IGD', 'code' => 'IGD01']);
        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($this->unit);

        $indicator = Indicator::create([
            'judul_indikator'  => 'Kelengkapan RM',
            'layer'            => 'unit',
            'target_pencapaian' => 80.0,
            'target_type'      => 'maximize',
            'is_active'        => true,
        ]);

        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => [
                'judul_indikator'  => $indicator->judul_indikator,
                'target_pencapaian' => 80.0,
                'target_type'      => 'maximize',
            ],
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $this->unit->id,
        ]);

        Cache::flush();

        $this->actingAs($this->manager);
        Filament::setCurrentPanel('unit');
    }

    public function test_submit_bulanan_mengisi_tableData(): void
    {
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->manager->id,
            'input_date'        => '2026-01-15',
            'numerator_value'   => 80,
            'denominator_value' => 100,
        ]);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertSet('filtersDirty', false)
            ->assertSet('tableData', fn ($data) => count($data) === 1);
    }

    public function test_submit_tanpa_periode_tableData_kosong(): void
    {
        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', null)
            ->call('submit')
            ->assertSet('tableData', []);
    }

    public function test_submit_tanpa_unit_tableData_kosong(): void
    {
        // Manager tanpa unit → fallback unit_id jadi null → guard trigger
        $managerNoUnit = User::factory()->create(['is_active' => true]);
        $managerNoUnit->assignRole('penanggungjawab_unit');
        $this->actingAs($managerNoUnit);

        Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->call('submit')
            ->assertHasErrors()
            ->assertSet('tableData', []);
    }

    public function test_submit_bulanan_dengan_bulan_invalid_gagal_validasi(): void
    {
        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 99)
            ->set('data.tahun', 2026)
            ->call('submit')
            ->assertHasErrors()
            ->assertSet('tableData', [])
            ->assertSet('filtersDirty', true);
    }

    public function test_akumulasi_capaian_pakai_sum_n_dibagi_sum_d_bukan_avg(): void
    {
        // Jan: 10/20=50%, Feb: 90/100=90% → avg=70%, tapi SUM(N)/SUM(D)=100/120=83.33%
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->manager->id,
            'input_date'        => '2026-01-10',
            'numerator_value'   => 10,
            'denominator_value' => 20,
        ]);
        DailyInput::create([
            'mapping_id'        => $this->mapping->id,
            'entered_by'        => $this->manager->id,
            'input_date'        => '2026-02-10',
            'numerator_value'   => 90,
            'denominator_value' => 100,
        ]);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertEquals(83.33, $tableData[0]['akumulasi_capaian']);
        $this->assertEquals('Tercapai', $tableData[0]['akumulasi_status']); // 83.33 >= 80
    }

    public function test_columns_bulanan_satu_kolom(): void
    {
        $component = Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 3); // Maret

        $this->assertEquals(['Mar'], $component->get('columns'));
    }

    public function test_columns_triwulan_tiga_kolom(): void
    {
        $component = Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 2); // TW2 = Apr-Jun

        $this->assertEquals(['Apr', 'Mei', 'Jun'], $component->get('columns'));
    }

    public function test_columns_tahunan_12_kolom(): void
    {
        $component = Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'tahunan');

        $this->assertCount(12, $component->get('columns'));
    }

    public function test_submit_tanpa_data_akumulasi_null(): void
    {
        // Indikator ada tapi tidak ada DailyInput
        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertNull($tableData[0]['akumulasi_capaian']);
        $this->assertNull($tableData[0]['akumulasi_status']);
    }
}
