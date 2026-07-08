<?php

namespace Tests\Feature\Livewire\Unit;

use App\Livewire\Unit\DailyInputForm;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DailyInputFormTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $unit;
    protected $mapping;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->user = User::factory()->create();
        $this->unit = Unit::factory()->create();
        
        // Attach user to unit
        $this->user->units()->attach($this->unit->id);
        $this->actingAs($this->user);

        $book = Book::factory()->create(['status' => 'active', 'year' => now()->year]);
        $indicator = Indicator::factory()->create();
        
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['target' => 100],
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);
        
        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan;
        // updateOrCreate hanya memastikan is_open sesuai kebutuhan test.
        SubmissionPeriod::updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $this->unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
        ], [
            'is_open' => true,
        ]);
    }

    public function test_renders_successfully()
    {
        Livewire::test(DailyInputForm::class, ['mapping_id' => $this->mapping->id])
            ->assertStatus(200);
    }

    public function test_can_save_valid_input()
    {
        Livewire::test(DailyInputForm::class, ['mapping_id' => $this->mapping->id])
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $this->mapping->id,
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);
    }

    public function test_cannot_save_n_greater_than_d()
    {
        Livewire::test(DailyInputForm::class, ['mapping_id' => $this->mapping->id])
            ->set('numerator_value', 15)
            ->set('denominator_value', 10)
            ->call('save')
            ->assertHasErrors(['numerator_value' => 'Numerator tidak boleh melebihi Denumerator.']);

        $this->assertDatabaseCount('daily_inputs', 0);
    }

    public function test_cannot_save_d_zero_and_n_greater_than_zero()
    {
        Livewire::test(DailyInputForm::class, ['mapping_id' => $this->mapping->id])
            ->set('numerator_value', 5)
            ->set('denominator_value', 0)
            ->call('save')
            ->assertHasErrors(['numerator_value' => 'Numerator harus 0 jika Denumerator 0.']);

        $this->assertDatabaseCount('daily_inputs', 0);
    }

    public function test_can_save_n_zero_and_d_zero()
    {
        Livewire::test(DailyInputForm::class, ['mapping_id' => $this->mapping->id])
            ->set('numerator_value', 0)
            ->set('denominator_value', 0)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('daily_inputs', [
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);
    }

    public function test_cannot_save_when_period_is_locked()
    {
        SubmissionPeriod::where('unit_id', $this->unit->id)->update(['is_open' => false]);

        Livewire::test(DailyInputForm::class, ['mapping_id' => $this->mapping->id])
            ->set('numerator_value', 5)
            ->set('denominator_value', 10)
            ->assertSet('is_locked', true)
            ->call('save');

        $this->assertDatabaseCount('daily_inputs', 0);
    }
}
