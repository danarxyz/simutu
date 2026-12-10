<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\MonitoringPengisian;
use App\Livewire\Admin\MonitoringPengisian as MonitoringPengisianComponent;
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
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringPengisianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(MonitoringPengisian::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(MonitoringPengisian::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(MonitoringPengisian::class)->assertSuccessful();
    }

    public function test_input_terakhir_uses_latest_input_activity_not_latest_complete_day(): void
    {
        $this->actingAs($this->admin);
        $mapping = $this->createMappingForUnit();
        $activityAt = now()->setDate(today()->year, today()->month, min(10, today()->day))->setTime(14, 30);

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->startOfMonth()->toDateString(),
            'denominator_value' => 10,
            'created_at' => today()->startOfMonth(),
            'updated_at' => today()->startOfMonth(),
        ]);
        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => $activityAt->toDateString(),
            'numerator_value' => 0,
            'denominator_value' => 0,
            'created_at' => $activityAt,
            'updated_at' => $activityAt,
        ]);

        $stats = Livewire::test(MonitoringPengisianComponent::class)
            ->get('unitStats');

        $unitStat = $stats->first(fn (array $stat): bool => $stat['unit']->is($mapping->unit));

        $this->assertSame($activityAt->toDateTimeString(), $unitStat['last_input']->toDateTimeString());
    }

    public function test_current_month_days_elapsed_does_not_count_future_dates(): void
    {
        $this->actingAs($this->admin);
        $mapping = $this->createMappingForUnit();

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->toDateString(),
        ]);

        $stats = Livewire::test(MonitoringPengisianComponent::class)
            ->get('unitStats');

        $unitStat = $stats->first(fn (array $stat): bool => $stat['unit']->is($mapping->unit));

        $this->assertSame(today()->day, $unitStat['days_elapsed']);
    }

    public function test_ringkasan_menyebut_unit_yang_belum_lengkap_dan_aksi_tetap_ada(): void
    {
        $this->actingAs($this->admin);
        $this->createMappingForUnit();

        Livewire::test(MonitoringPengisianComponent::class)
            ->assertSee('1 dari 1 unit belum lengkap bulan ini.')
            ->assertSee('1 belum mengisi, 0 sebagian.')
            ->assertSee('Monitor');
    }

    public function test_ringkasan_tidak_muncul_bila_tidak_ada_unit_beraktif_indikator(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MonitoringPengisianComponent::class)
            ->assertDontSee('unit belum lengkap bulan ini');
    }

    private function createMappingForUnit(): IndicatorUnitMapping
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }
}
