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
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DebugRejectTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_debug_reject(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('unit'));
        
        $unit = Unit::factory()->create();
        $pj = User::factory()->create(['is_active' => true]);
        $pj->assignRole('penanggungjawab_unit');
        $pj->units()->attach($unit);

        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $indicator = Indicator::factory()->create(['target_pencapaian' => 80, 'target_type' => 'maximize']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
        DB::table('indicator_unit_mappings')->where('id', $mapping->id)->update(['created_at' => now()->startOfMonth()->subDay()]);

        $period = SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_year' => now()->year,
            'period_month' => now()->month,
            'is_open' => true,
            'validation_status' => 'pending',
            'submitted_at' => now(),
            'submitted_by' => $pj->id,
        ]);

        $this->actingAs($pj);

        // Try step by step 
        $component = Livewire::test(RiwayatHarian::class);
        $component->mountAction('validateIndicator', ['mapping_id' => $mapping->id]);
        
        dump(['mounted_actions_count' => count($component->instance()->mountedActions)]);
        dump(['mounted_actions_0' => $component->instance()->mountedActions[0] ?? null]);
        
        $component->set('mountedActions.0.data.note', '');
        $component->set('mountedActions.0.data.mapping_id', $mapping->id);
        $component->mountAction('tidak_valid');
        
        dump(['after_mount_tidak_valid_count' => count($component->instance()->mountedActions)]);
        dump(['mounted_actions_after' => $component->instance()->mountedActions]);
        
        $this->assertTrue(true);
    }
}
