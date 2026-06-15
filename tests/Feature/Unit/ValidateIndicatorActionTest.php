<?php

namespace Tests\Feature\Unit;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Filament\Unit\Pages\RiwayatHarian;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ValidateIndicatorActionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;
    private User $pj;
    private User $pengisi;
    private IndicatorUnitMapping $mapping;
    private SubmissionPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->unit = Unit::factory()->create();

        $this->pj = User::factory()->create(['is_active' => true]);
        $this->pj->assignRole('penanggungjawab_unit');
        $this->pj->units()->attach($this->unit);

        $this->pengisi = User::factory()->create(['is_active' => true]);
        $this->pengisi->assignRole('pengisi_data_unit');
        $this->pengisi->units()->attach($this->unit);

        $lastMonth = now()->subMonth();
        $book = Book::factory()->create(['year' => $lastMonth->year, 'status' => 'active']);
        $indicator = Indicator::factory()->create(['target_pencapaian' => 80, 'target_type' => 'maximize']);
        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $this->unit->id,
            'created_at'        => $lastMonth->startOfMonth()->subDay(),
        ]);

        $this->period = SubmissionPeriod::create([
            'book_id'           => $book->id,
            'unit_id'           => $this->unit->id,
            'period_year'       => $lastMonth->year,
            'period_month'      => $lastMonth->month,
            'is_open'           => true,
            'validation_status' => 'pending',
            'submitted_at'      => now(),
            'submitted_by'      => $this->pengisi->id,
        ]);
    }

    public function test_pj_bisa_approve_indikator(): void
    {
        $this->actingAs($this->pj);

        Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])
            ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
            ->set('mountedActions.0.data.note', 'Data sudah benar.')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('indicator_validations', [
            'submission_period_id' => $this->period->id,
            'mapping_id'           => $this->mapping->id,
            'status'               => 'approved',
            'validated_by'         => $this->pj->id,
        ]);
    }

    public function test_tidak_valid_tanpa_catatan_ditolak(): void
    {
        $this->actingAs($this->pj);

        Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])
            ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
            ->set('mountedActions.0.data.note', '')
            ->callMountedAction('tidak_valid')
            ->assertHasErrors(['mountedActions.0.data.note']);

        $this->assertDatabaseMissing('indicator_validations', [
            'submission_period_id' => $this->period->id,
            'mapping_id'           => $this->mapping->id,
        ]);
    }

    public function test_pj_bisa_reject_indikator_dengan_catatan(): void
    {
        $this->actingAs($this->pj);

        Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])
            ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
            ->set('mountedActions.0.data.note', 'Numerator tidak konsisten.')
            ->callMountedAction('tidak_valid')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('indicator_validations', [
            'submission_period_id' => $this->period->id,
            'mapping_id'           => $this->mapping->id,
            'status'               => 'rejected',
            'note'                 => 'Numerator tidak konsisten.',
        ]);
    }

    public function test_approve_indikator_terakhir_membuat_period_approved(): void
    {
        $this->actingAs($this->pj);

        Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])
            ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
            ->set('mountedActions.0.data.note', '')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertDatabaseHas('submission_periods', [
            'id'                => $this->period->id,
            'validation_status' => 'approved',
            'validated_by'      => $this->pj->id,
        ]);
    }

    public function test_modal_prefill_catatan_dari_review_sebelumnya(): void
    {
        IndicatorValidation::create([
            'submission_period_id' => $this->period->id,
            'mapping_id'           => $this->mapping->id,
            'status'               => 'approved',
            'validated_by'         => $this->pj->id,
            'validated_at'         => now(),
            'note'                 => 'Catatan sebelumnya.',
        ]);

        $this->actingAs($this->pj);

        $component = Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id]);

        $this->assertEquals(
            'Catatan sebelumnya.',
            $component->instance()->mountedActionsData[0]['note'] ?? ''
        );
    }

    public function test_non_pj_tidak_bisa_trigger_action(): void
    {
        $this->actingAs($this->pengisi);

        Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])
            ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
            ->set('mountedActions.0.data.note', 'Coba approve.')
            ->callMountedAction();

        $this->assertDatabaseMissing('indicator_validations', [
            'submission_period_id' => $this->period->id,
        ]);
    }

    public function test_mapping_unit_lain_tidak_bisa_divalidasi(): void
    {
        $otherUnit    = Unit::factory()->create();
        $otherBook    = Book::factory()->create(['year' => now()->subMonth()->year]);
        $otherInd     = Indicator::factory()->create();
        $otherBi      = BookIndicator::create([
            'book_id'       => $otherBook->id,
            'indicator_id'  => $otherInd->id,
            'snapshot_data' => $otherInd->toArray(),
        ]);
        $otherMapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $otherBi->id,
            'unit_id'           => $otherUnit->id,
        ]);

        $this->actingAs($this->pj);

        Livewire::test(RiwayatHarian::class, [
            'urlUnitId' => $this->unit->id,
            'urlMonth'  => now()->subMonth()->format('Y-m'),
        ])
            ->mountAction('validateIndicator', ['mapping_id' => $otherMapping->id])
            ->set('mountedActions.0.data.note', '')
            ->callMountedAction();

        $this->assertDatabaseMissing('indicator_validations', [
            'mapping_id' => $otherMapping->id,
        ]);
    }
}
