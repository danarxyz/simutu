<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\RiwayatHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\WaNotificationService;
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

    private function scaffoldMapping(Unit $unit, array $attributes = []): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80,
            'target_type' => 'maximize',
        ]);
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        if (isset($attributes['created_at'])) {
            $mapping->timestamps = false;
            $mapping->created_at = $attributes['created_at'];
            $mapping->save();
            $mapping->timestamps = true;
        }

        return $mapping;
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

    // ─── Table data (matrix) ─────────────────────────────────────────────────

    public function test_rows_diisi_dari_daily_input(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);
        $today = Carbon::today();

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => $today->toDateString(),
            'numerator_value' => 8,
            'denominator_value' => 10,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $tableData = $component->instance()->tableData;
        $this->assertNotEmpty($tableData);

        $row = collect($tableData)->firstWhere('mapping_id', $mapping->id);
        $this->assertNotNull($row);

        $day = $today->day;
        $this->assertFalse($row['days'][$day]['empty']);
        $this->assertEquals(80.0, $row['days'][$day]['capaian']);
    }

    public function test_row_kosong_untuk_hari_tanpa_input(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $tableData = $component->instance()->tableData;
        $row = collect($tableData)->firstWhere('mapping_id', $mapping->id);
        $this->assertNotNull($row);

        $emptyDays = collect($row['days'])->where('empty', true);
        $this->assertNotEmpty($emptyDays);
    }

    public function test_row_no_patient_ketika_n0_d0(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);
        $today = Carbon::today();

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => $today->toDateString(),
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $row = collect($component->instance()->tableData)->firstWhere('mapping_id', $mapping->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['days'][$today->day]['no_patient']);
    }

    public function test_status_tercapai_ketika_melewati_target_maximize(): void
    {
        $mapping = $this->scaffoldMapping($this->unit); // target 80% maximize
        $today = Carbon::today();

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => $today->toDateString(),
            'numerator_value' => 9,
            'denominator_value' => 10,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(RiwayatHarian::class);

        $row = collect($component->instance()->tableData)->firstWhere('mapping_id', $mapping->id);
        $this->assertNotNull($row);
        $this->assertEquals('Tercapai', $row['days'][$today->day]['status']);
    }

    public function test_table_data_kosong_jika_tidak_ada_mapping_untuk_unit(): void
    {
        $unitTanpaMapping = Unit::factory()->create();
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('penanggungjawab_unit');
        $user->units()->attach($unitTanpaMapping);

        $this->actingAs($user);
        $component = Livewire::test(RiwayatHarian::class);

        $this->assertEmpty($component->instance()->tableData);
    }

    // ─── Phase 3: Finalize ────────────────────────────────────────────────────

    public function test_finalize_period_action_approves_period_and_sends_toast(): void
    {
        $this->actingAs($this->manager);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $mapping = $this->scaffoldMapping($this->unit);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $this->unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $mapping->id,
            'status' => 'approved',
            'validated_by' => $this->manager->id,
            'validated_at' => now(),
        ]);

        $waMock = \Mockery::mock(WaNotificationService::class);
        $waMock->shouldIgnoreMissing();
        $this->app->instance(WaNotificationService::class, $waMock);

        Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
            ->callAction('finalizePeriod')
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'approved',
        ]);
    }

    public function test_finalize_period_action_not_available_when_not_all_reviewed(): void
    {
        $this->actingAs($this->manager);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $mapping1 = $this->scaffoldMapping($this->unit);
        $this->scaffoldMapping($this->unit); // second unreviewed

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $this->unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $mapping1->id,
            'status' => 'approved',
            'validated_by' => $this->manager->id,
            'validated_at' => now(),
        ]);

        // reviewSummary['all_reviewed'] = false → action should be hidden
        Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
            ->assertActionHidden('finalizePeriod');
    }

    // ─── Phase 4: Bulk Approve ────────────────────────────────────────────────

    public function test_approve_all_remaining_approves_pending_indicators(): void
    {
        $this->actingAs($this->manager);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $beforePeriod = Carbon::create($year, $month, 1)->subDay();
        $mapping1 = $this->scaffoldMapping($this->unit, ['created_at' => $beforePeriod]);
        $mapping2 = $this->scaffoldMapping($this->unit, ['created_at' => $beforePeriod]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $this->unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        // mapping1 already rejected — should NOT be overwritten
        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $mapping1->id,
            'status' => 'rejected',
            'validated_by' => $this->manager->id,
            'validated_at' => now(),
            'note' => 'Salah input',
        ]);

        Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
            ->callAction('approveAllRemaining')
            ->assertHasNoActionErrors()
            ->assertNotified();

        // mapping1 stays rejected
        $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping1->id, 'status' => 'rejected']);
        // mapping2 (previously unreviewed) now approved
        $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping2->id, 'status' => 'approved']);
        // period still pending (finalize is still required)
        $this->assertDatabaseHas('submission_periods', ['id' => $period->id, 'validation_status' => 'pending']);
    }

    public function test_approve_all_remaining_hidden_when_nothing_pending(): void
    {
        $this->actingAs($this->manager);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $mapping = $this->scaffoldMapping($this->unit);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $this->unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $mapping->id,
            'status' => 'approved',
            'validated_by' => $this->manager->id,
            'validated_at' => now(),
        ]);

        Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
            ->assertActionHidden('approveAllRemaining');
    }

    public function test_matriks_indikator_memiliki_dua_kolom_identitas_sticky(): void
    {
        foreach ([
            resource_path('views/filament/unit/pages/riwayat-harian.blade.php'),
            resource_path('views/filament/unit/pages/laporan-unit.blade.php'),
            resource_path('views/filament/admin/pages/laporan-unit.blade.php'),
            resource_path('views/filament/admin/pages/laporan-rs.blade.php'),
        ] as $viewPath) {
            $markup = file_get_contents($viewPath);

            $this->assertSame(2, substr_count($markup, 'data-sticky-column="number"'), $viewPath);
            $this->assertSame(2, substr_count($markup, 'data-sticky-column="indicator"'), $viewPath);
            $this->assertStringContainsString('class="isolate overflow-x-auto', $markup);
            $this->assertStringContainsString('data-sticky-column="number" class="sticky left-0', $markup);
            $this->assertStringContainsString('data-sticky-column="indicator" class="sticky left-12', $markup);
        }
    }
}
