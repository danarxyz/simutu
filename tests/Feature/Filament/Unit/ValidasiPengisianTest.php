<?php

namespace Tests\Feature\Filament\Unit;

use App\Filament\Unit\Pages\ValidasiPengisian;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ValidasiPengisianTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    public function test_pengisi_data_unit_cannot_access_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)
            ->get('/unit/validasi-pengisian')
            ->assertForbidden();
    }

    public function test_penanggungjawab_can_access_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $user->units()->attach($unit);

        $this->actingAs($user)
            ->get('/unit/validasi-pengisian')
            ->assertSuccessful();
    }

    public function test_shows_only_pending_periods_for_pj_units(): void
    {
        $pj = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        $otherUnit = Unit::factory()->create();

        $pendingPeriod = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => now()->subMonth()->month,
            'period_year' => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        // Period in other unit — should not appear
        SubmissionPeriod::factory()->create([
            'unit_id' => $otherUnit->id,
            'period_month' => now()->subMonth()->month,
            'period_year' => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        // Draft period — should not appear
        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => now()->subMonths(2)->month,
            'period_year' => now()->subMonths(2)->year,
            'validation_status' => null,
        ]);

        $this->actingAs($pj);
        $component = Livewire::test(ValidasiPengisian::class);

        $periods = $component->get('pendingPeriods');
        $this->assertCount(1, $periods);
        $this->assertSame($pendingPeriod->id, $periods[0]['id']);
    }

    public function test_approved_periods_shown_in_separate_list(): void
    {
        $pj = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => now()->subMonth()->month,
            'period_year' => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => now()->subMonths(2)->month,
            'period_year' => now()->subMonths(2)->year,
            'validation_status' => 'approved',
        ]);

        $this->actingAs($pj);
        $component = Livewire::test(ValidasiPengisian::class);

        $this->assertCount(1, $component->get('pendingPeriods'));
        $this->assertCount(1, $component->get('approvedPeriods'));
    }

    public function test_pending_period_has_review_url_pointing_to_riwayat_harian(): void
    {
        $pj = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => 5,
            'period_year' => 2026,
            'validation_status' => 'pending',
        ]);

        $this->actingAs($pj);
        $component = Livewire::test(ValidasiPengisian::class);

        $pending = $component->get('pendingPeriods');
        $this->assertStringContainsString('riwayat-harian', $pending[0]['review_url']);
        $this->assertStringContainsString('unit_id='.$unit->id, $pending[0]['review_url']);
        $this->assertStringContainsString('month=2026-05', $pending[0]['review_url']);
    }
}
