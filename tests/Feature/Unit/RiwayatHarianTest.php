<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\RiwayatHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RiwayatHarianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;
    private User $manager;
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::factory()->create();

        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($this->unit);

        $this->operator = User::factory()->create(['is_active' => true]);
        $this->operator->assignRole('pengisi_data_unit');
        $this->operator->units()->attach($this->unit);

        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    private function scaffoldMapping(Unit $unit): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80,
            'target_type'       => 'maximize',
        ]);
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);
    }

    // ─── Access ──────────────────────────────────────────────────────────────

    public function test_unit_manager_bisa_render(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(RiwayatHarian::class)->assertSuccessful();
    }

    public function test_unit_operator_bisa_render(): void
    {
        $this->actingAs($this->operator);
        Livewire::test(RiwayatHarian::class)->assertSuccessful();
    }

    // ─── Mount ───────────────────────────────────────────────────────────────

    public function test_mount_auto_pilih_unit_pertama(): void
    {
        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $this->assertEquals($this->unit->id, $component->instance()->selectedUnitId);
    }

    public function test_mount_set_bulan_dan_tahun_saat_ini(): void
    {
        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $this->assertEquals((int) now()->format('m'), $component->instance()->selectedMonthNum);
        $this->assertEquals((int) now()->format('Y'), $component->instance()->selectedYear);
    }

    // ─── Unit scoping ────────────────────────────────────────────────────────

    public function test_unit_options_hanya_unit_milik_user(): void
    {
        $otherUnit = Unit::factory()->create();

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $unitIds = collect($component->instance()->unitOptions)->pluck('id')->toArray();
        $this->assertContains($this->unit->id, $unitIds);
        $this->assertNotContains($otherUnit->id, $unitIds);
    }

    public function test_user_dengan_banyak_unit_lihat_semua_unitnya(): void
    {
        $unit2 = Unit::factory()->create();
        $this->manager->units()->attach($unit2);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $this->assertCount(2, $component->instance()->unitOptions);
    }

    // ─── Rows ────────────────────────────────────────────────────────────────

    public function test_rows_diisi_dari_daily_input(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);
        $today   = Carbon::today();

        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $this->manager->id,
            'input_date'        => $today->toDateString(),
            'numerator_value'   => 8,
            'denominator_value' => 10,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class)
            ->set('selectedMappingId', $mapping->id);

        $rows = $component->instance()->rows;
        $this->assertNotEmpty($rows);

        $filledRow = collect($rows)->first(fn ($r) => ! $r['empty']);
        $this->assertNotNull($filledRow);
        $this->assertEquals('80%', $filledRow['capaian']);
    }

    public function test_row_kosong_untuk_hari_tanpa_input(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class)
            ->set('selectedMappingId', $mapping->id);

        $emptyRows = collect($component->instance()->rows)->where('empty', true);
        $this->assertNotEmpty($emptyRows);
    }

    public function test_row_no_patient_ketika_n0_d0(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);

        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $this->manager->id,
            'input_date'        => Carbon::today()->toDateString(),
            'numerator_value'   => 0,
            'denominator_value' => 0,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class)
            ->set('selectedMappingId', $mapping->id);

        $noPatientRow = collect($component->instance()->rows)
            ->first(fn ($r) => $r['no_patient'] === true);

        $this->assertNotNull($noPatientRow);
        $this->assertEquals('Tdk Ada Pasien', $noPatientRow['capaian']);
    }

    public function test_status_tercapai_ketika_melewati_target_maximize(): void
    {
        $mapping = $this->scaffoldMapping($this->unit); // target 80% maximize

        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $this->manager->id,
            'input_date'        => Carbon::today()->toDateString(),
            'numerator_value'   => 9,
            'denominator_value' => 10,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class)
            ->set('selectedMappingId', $mapping->id);

        $row = collect($component->instance()->rows)->first(fn ($r) => ! $r['empty'] && ! $r['no_patient']);
        $this->assertEquals('Tercapai', $row['status']);
    }

    public function test_rows_kosong_jika_tidak_ada_mapping_dipilih(): void
    {
        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class)
            ->set('selectedMappingId', null);

        $this->assertEmpty($component->instance()->rows);
    }
}
