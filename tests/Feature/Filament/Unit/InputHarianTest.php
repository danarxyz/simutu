<?php

namespace Tests\Feature\Filament\Unit;

use App\Filament\Unit\Pages\InputHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InputHarianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    private function createMappingWithYear(int $unitId, int $year, array $attrs = []): IndicatorUnitMapping
    {
        $book = Book::factory()->create(['year' => $year]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::factory()->create(array_merge([
            'unit_id' => $unitId,
            'book_indicator_id' => $bookIndicator->id,
        ], $attrs));
    }

    public function test_pengisi_cannot_edit_approved_period(): void
    {
        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => now()->year]);
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => now()->subMonth()->month,
            'period_year' => now()->subMonth()->year,
            'is_open' => true,
            'validation_status' => 'approved',
        ]);

        $mapping = $this->createMappingWithYear($unit->id, now()->year);

        $this->actingAs($pengisi);

        // selectMapping should show a toast and NOT set selectedMappingId
        Livewire::test(InputHarian::class)
            ->call('selectMapping', $mapping->id)
            ->assertNotified()
            ->assertSet('selectedMappingId', null);
    }

    public function test_period_progress_reflects_snapshot_mapping_count(): void
    {
        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        // One snapshot mapping (before period start), one added mid-month (not counted)
        $snapshotMapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);
        $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->addDays(10),
        ]);

        $daysInMonth = $periodStart->daysInMonth;
        foreach (range(1, $daysInMonth) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $snapshotMapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $this->actingAs($pengisi);

        $monthParam = $year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $component = Livewire::withQueryParams(['month' => $monthParam])
            ->test(InputHarian::class);

        $progress = $component->get('periodProgress');
        $this->assertTrue($progress['is_complete']);
        $this->assertSame($daysInMonth, $progress['filled_days']);
    }
}
