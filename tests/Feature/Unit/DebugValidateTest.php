<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\RiwayatHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DebugValidateTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_debug_active_period(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('unit'));
        
        $unit = Unit::factory()->create();
        $pj = User::factory()->create(['is_active' => true]);
        $pj->assignRole('penanggungjawab_unit');
        $pj->units()->attach($unit);

        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $indicator = Indicator::factory()->create(['target_pencapaian' => 80, 'target_type' => 'maximize']);
        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        $period = SubmissionPeriod::create([
            'book_id'           => $book->id,
            'unit_id'           => $unit->id,
            'period_year'       => now()->year,
            'period_month'      => now()->month,
            'is_open'           => true,
            'validation_status' => 'pending',
            'submitted_at'      => now(),
            'submitted_by'      => $pj->id,
        ]);

        $this->actingAs($pj);

        $component = Livewire::test(RiwayatHarian::class);
        $instance = $component->instance();
        
        dump([
            'isPj' => $instance->isPj,
            'selectedUnitId' => $instance->selectedUnitId,
            'activePeriodId' => $instance->activePeriodId,
            'periodValidationStatus' => $instance->periodValidationStatus,
            'unitOptions' => $instance->unitOptions,
            'period_id' => $period->id,
        ]);
        
        $this->assertNotNull($instance->activePeriodId, 'activePeriodId should not be null');
        $this->assertEquals($period->id, $instance->activePeriodId);
    }
}
