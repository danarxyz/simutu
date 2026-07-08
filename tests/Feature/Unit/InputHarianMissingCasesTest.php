<?php

namespace Tests\Feature\Unit;

use App\Livewire\Unit\DailyInputForm;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InputHarianMissingCasesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    /**
     * Scaffold a unit_operator with a full mapping chain and a submission period.
     *
     * @return array{0: Unit, 1: User, 2: IndicatorUnitMapping}
     */
    private function scaffoldMapping(bool $periodOpen = true): array
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.0,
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

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan;
        // updateOrCreate hanya memastikan is_open sesuai kebutuhan test.
        SubmissionPeriod::updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
        ], [
            'is_open' => $periodOpen,
        ]);

        $this->actingAs($operator);

        return [$unit, $operator, $mapping];
    }

    /**
     * Future date is effectively blocked because there is no open submission period
     * for a future month. The component sets is_locked = true and save() aborts.
     */
    public function test_input_tanggal_masa_depan_ditolak(): void
    {
        [, , $mapping] = $this->scaffoldMapping(periodOpen: true);

        $futureDate = now()->addMonths(1)->format('Y-m-d');

        // No SubmissionPeriod exists for the future month → is_locked = true on mount
        Livewire::test(DailyInputForm::class, [
            'mapping_id' => $mapping->id,
            'date'       => $futureDate,
        ])
            ->assertSet('is_locked', true)
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->call('save');

        $this->assertDatabaseCount('daily_inputs', 0);
    }

    /**
     * When the submission period is closed (is_open = false), the component
     * sets is_locked = true and save() should not persist any data.
     */
    public function test_periode_terkunci_blokir_input(): void
    {
        [, , $mapping] = $this->scaffoldMapping(periodOpen: false);

        Livewire::test(DailyInputForm::class, [
            'mapping_id' => $mapping->id,
        ])
            ->assertSet('is_locked', true)
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->call('save');

        $this->assertDatabaseCount('daily_inputs', 0);
    }

    /**
     * Saving today's date with valid N and D should succeed when the period is open.
     */
    public function test_input_hari_ini_valid(): void
    {
        [, , $mapping] = $this->scaffoldMapping(periodOpen: true);

        Livewire::test(DailyInputForm::class, [
            'mapping_id' => $mapping->id,
            'date'       => now()->toDateString(),
        ])
            ->assertSet('is_locked', false)
            ->set('numerator_value', 7)
            ->set('denominator_value', 10)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id'       => $mapping->id,
            'numerator_value'  => 7,
            'denominator_value' => 10,
        ]);
    }

    /**
     * N > D must be rejected with a validation error and no database record created.
     */
    public function test_n_lebih_besar_dari_d_ditolak(): void
    {
        [, , $mapping] = $this->scaffoldMapping(periodOpen: true);

        Livewire::test(DailyInputForm::class, [
            'mapping_id' => $mapping->id,
            'date'       => now()->toDateString(),
        ])
            ->set('numerator_value', 15)
            ->set('denominator_value', 10)
            ->call('save')
            ->assertHasErrors(['numerator_value']);

        $this->assertDatabaseCount('daily_inputs', 0);
    }
}
