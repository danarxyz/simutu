<?php

namespace Tests\Feature\Principles;

use App\Enums\BookStatus;
use App\Filament\Unit\Pages\InputHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Indikator keuangan boleh N > D; indikator lain tetap dibatasi N <= D. */
class RasioKeuanganTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function mapping(bool $bolehLebih): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create([
            'satuan_pengukur' => 'persentase', 'target_pencapaian' => 100, 'target_type' => 'maximize',
            'boleh_lebih_dari_100' => $bolehLebih,
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => Book::factory()->create(['year' => 2026, 'status' => BookStatus::Active])->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->fresh()->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => Unit::factory()->create()->id,
        ]);
    }

    private function isi(IndicatorUnitMapping $mapping, float $n, float $d): DailyInput
    {
        return DailyInput::create([
            'mapping_id' => $mapping->id, 'input_date' => '2026-12-01', 'entered_by' => User::factory()->create()->id,
            'numerator_value' => $n, 'denominator_value' => $d,
        ]);
    }

    public function test_nilai_rupiah_di_atas_penyebut_tersimpan_dan_capaian_tidak_dipotong(): void
    {
        $mapping = $this->mapping(true);
        $this->isi($mapping, 12_500_000_000, 10_000_000_000);

        $capaian = (new LaporanService(new RateCalculation))->getCapaianBulanan($mapping->id, 2026, 12);

        $this->assertEquals(125, $capaian['capaian_persen']);
        $this->assertSame('≥ 100%', $mapping->bookIndicator->targetLabel());
    }

    public function test_penyebut_nol_ditolak_untuk_rasio_keuangan(): void
    {
        $this->expectException(ValidationException::class);
        $this->isi($this->mapping(true), 0, 0);
    }

    public function test_indikator_biasa_tetap_menolak_n_di_atas_d(): void
    {
        $this->expectException(ValidationException::class);
        $this->isi($this->mapping(false), 11, 10);
    }

    public function test_mencentang_di_kamus_meneruskan_izin_ke_buku_berjalan(): void
    {
        $mapping = $this->mapping(false);
        $mapping->bookIndicator->indicator->update(['boleh_lebih_dari_100' => true]);

        $this->assertTrue($mapping->bookIndicator->fresh()->bolehMelebihi());
        $this->assertEquals(100, $mapping->bookIndicator->fresh()->snapshot_data['target_pencapaian']);
        $this->assertTrue($this->isi($mapping->fresh(), 11, 10)->boleh_lebih);
    }

    public function test_operator_menyimpan_rasio_keuangan_lewat_input_harian(): void
    {
        $this->travelTo('2026-12-05 09:00:00');
        Filament::setCurrentPanel(Filament::getPanel('unit'));
        $mapping = $this->mapping(true);
        SubmissionPeriod::updateOrCreate(
            ['book_id' => $mapping->bookIndicator->book_id, 'unit_id' => $mapping->unit_id, 'period_month' => 12, 'period_year' => 2026],
            ['is_open' => true, 'open_until' => null],
        );
        $pengisi = User::factory()->create(['is_active' => true]);
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($mapping->unit_id);

        Livewire::actingAs($pengisi)->test(InputHarian::class)
            ->call('selectDate', '2026-12-05')
            ->assertSet("inputs.{$mapping->id}.boleh_lebih", true)
            ->call('requestConfirm', $mapping->id, '0', '0')
            ->assertSet("inputs.{$mapping->id}.error", 'Penyebut harus lebih dari 0.')
            ->call('requestConfirm', $mapping->id, '12500000000', '10000000000')
            ->assertSet('showConfirmModal', true)
            ->assertSee('Rp 12.500.000.000')
            ->assertSee('Rp 10.000.000.000')
            ->call('saveOne')
            ->assertSee('125');

        $this->assertEquals(12_500_000_000, DailyInput::withoutGlobalScopes()->sole()->numerator_value);
    }

    public function test_layar_lama_tidak_perlu_dimuat_ulang_setelah_izin_dinyalakan(): void
    {
        $this->travelTo('2026-12-05 09:00:00');
        Filament::setCurrentPanel(Filament::getPanel('unit'));
        $mapping = $this->mapping(false);
        SubmissionPeriod::updateOrCreate(
            ['book_id' => $mapping->bookIndicator->book_id, 'unit_id' => $mapping->unit_id, 'period_month' => 12, 'period_year' => 2026],
            ['is_open' => true, 'open_until' => null],
        );
        $pengisi = User::factory()->create(['is_active' => true]);
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($mapping->unit_id);

        $layar = Livewire::actingAs($pengisi)->test(InputHarian::class)
            ->call('selectDate', '2026-12-05')
            ->assertSet("inputs.{$mapping->id}.boleh_lebih", false);

        // Admin menyalakan izin ketika layar operator sudah terbuka.
        $mapping->bookIndicator->indicator->update(['boleh_lebih_dari_100' => true]);

        $layar->call('requestConfirm', $mapping->id, '17238293963', '16449780505')
            ->assertSet("inputs.{$mapping->id}.boleh_lebih", true)
            ->assertSet("inputs.{$mapping->id}.error", '')
            ->assertSee('Rp 17.238.293.963')
            ->call('saveOne');

        $this->assertEquals(17_238_293_963, DailyInput::withoutGlobalScopes()->sole()->numerator_value);
    }
}
