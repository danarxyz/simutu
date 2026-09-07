<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Resources\DailyInputResource\Pages\CreateDailyInput;
use App\Filament\Unit\Resources\DailyInputResource\Pages\ListDailyInputs;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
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

class DailyInputResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function scaffoldOperator(): array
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
            'is_open' => true,
        ]);

        return [$unit, $operator, $mapping, $book];
    }

    public function test_operator_dapat_list_daily_inputs(): void
    {
        [, $operator, $mapping] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $operator->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);

        Livewire::test(ListDailyInputs::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_operator_tidak_lihat_input_unit_lain(): void
    {
        [, $operator] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        // Input milik unit lain
        $otherUnit = Unit::factory()->create();
        $otherOperator = User::factory()->create(['is_active' => true]);
        $otherIndicator = Indicator::factory()->create();
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $otherBi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $otherIndicator->id,
            'snapshot_data' => $otherIndicator->toArray(),
        ]);
        $otherMapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $otherBi->id,
            'unit_id' => $otherUnit->id,
        ]);
        DailyInput::create([
            'mapping_id' => $otherMapping->id,
            'entered_by' => $otherOperator->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 3,
            'denominator_value' => 10,
        ]);

        Livewire::test(ListDailyInputs::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_entered_by_tercatat_sebagai_user_yang_login(): void
    {
        [, $operator, $mapping] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        Livewire::test(CreateDailyInput::class)
            ->set('data.mapping_id', $mapping->id)
            ->set('data.input_date', now()->toDateString())
            ->set('data.numerator_value', 5)
            ->set('data.denominator_value', 10)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $mapping->id,
            'entered_by' => $operator->id,
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);
    }

    public function test_mapping_dari_buku_arsip_tidak_bisa_dipilih(): void
    {
        [$unit, $operator, $activeMapping, $activeBook] = $this->scaffoldOperator();

        // Buku tahun lalu yang sudah diarsipkan, indikator & mapping sama-sama masih ada di DB
        // (dipertahankan untuk laporan historis), tapi tidak boleh bisa dipilih untuk input baru.
        $archivedIndicator = Indicator::factory()->create();
        $archivedBook = Book::factory()->create(['year' => $activeBook->year - 1, 'status' => 'archived']);
        $archivedBookIndicator = BookIndicator::create([
            'book_id' => $archivedBook->id,
            'indicator_id' => $archivedIndicator->id,
            'snapshot_data' => $archivedIndicator->toArray(),
        ]);
        $archivedMapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $archivedBookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        Livewire::test(CreateDailyInput::class)
            ->set('data.mapping_id', $archivedMapping->id)
            ->set('data.input_date', now()->toDateString())
            ->set('data.numerator_value', 5)
            ->set('data.denominator_value', 10)
            ->call('create')
            ->assertHasFormErrors(['mapping_id']);

        $this->assertDatabaseMissing('daily_inputs', [
            'mapping_id' => $archivedMapping->id,
        ]);

        Livewire::test(CreateDailyInput::class)
            ->set('data.mapping_id', $activeMapping->id)
            ->set('data.input_date', now()->toDateString())
            ->set('data.numerator_value', 5)
            ->set('data.denominator_value', 10)
            ->call('create')
            ->assertHasNoFormErrors();
    }
}
