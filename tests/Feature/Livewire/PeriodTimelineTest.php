<?php

namespace Tests\Feature\Livewire;

use App\Enums\ExportStatus;
use App\Livewire\Admin\PeriodTimeline;
use App\Models\Export;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PeriodTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_timeline_shows_lock_and_unlock_events(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $unit = Unit::factory()->create();
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => 3,
            'period_year' => 2026,
            'is_open' => false,
        ]);

        activity('data')
            ->performedOn($period)
            ->causedBy($admin)
            ->withProperties(['subject_label' => 'Periode Maret 2026', 'attributes' => ['is_open' => false]])
            ->log('updated');

        Livewire::test(PeriodTimeline::class, ['submissionPeriodId' => $period->id])
            ->assertSee('2026')
            ->assertSee($admin->name);
    }

    public function test_timeline_shows_export_events(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $unit = Unit::factory()->create();
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => 3,
            'period_year' => 2026,
        ]);

        Export::factory()->create([
            'user_id' => $admin->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => [
                'unit_id' => $unit->id,
                'tahun' => 2026,
                'tampilan_periode' => 'bulanan',
                'dinamis' => 3,
            ],
        ]);

        Livewire::test(PeriodTimeline::class, ['submissionPeriodId' => $period->id])
            ->assertSee('PDF');
    }

    public function test_timeline_does_not_show_exports_from_other_periods(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $unit = Unit::factory()->create();
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => 5,
            'period_year' => 2026,
        ]);

        // Export untuk periode berbeda (bulan 3, bukan 5)
        Export::factory()->create([
            'user_id' => $admin->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => [
                'unit_id' => $unit->id,
                'tahun' => 2026,
                'tampilan_periode' => 'bulanan',
                'dinamis' => 3, // bulan 3, bukan 5
            ],
        ]);

        Livewire::test(PeriodTimeline::class, ['submissionPeriodId' => $period->id])
            ->assertDontSee('PDF');
    }
}
