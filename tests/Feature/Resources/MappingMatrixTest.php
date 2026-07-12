<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Pages\MappingMatrixPage;
use App\Livewire\PemetaanMatrix as MappingMatrix;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MappingMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Book $book;

    private Indicator $indicator;

    private Unit $unit;

    private BookIndicator $bi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);

        $this->book = Book::factory()->active()->create();
        $this->indicator = Indicator::factory()->create(['layer' => 'nasional']);
        $this->bi = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $this->indicator->id,
            'snapshot_data' => $this->indicator->toArray(),
        ]);
        $this->unit = Unit::factory()->create();
    }

    public function test_matrix_renders_after_filter_selected(): void
    {
        Livewire::test(MappingMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', 'nasional')
            ->call('initialize')
            ->assertSee($this->indicator->judul_indikator)
            ->assertSee($this->unit->name);
    }

    public function test_mapping_page_selects_active_unit_from_deep_link(): void
    {
        $requestedUnit = Unit::factory()->create([
            'name' => 'Kamar Operasi',
            'is_active' => true,
        ]);

        Livewire::withQueryParams(['unit_id' => $requestedUnit->id])
            ->test(MappingMatrixPage::class)
            ->assertSet('data.unit_id', $requestedUnit->id);
    }

    public function test_mapping_page_rejects_inactive_unit_from_deep_link(): void
    {
        $fallbackUnit = Unit::factory()->create([
            'name' => 'A Unit Aktif',
            'is_active' => true,
        ]);
        $inactiveUnit = Unit::factory()->create([
            'name' => 'Unit Nonaktif',
            'is_active' => false,
        ]);

        Livewire::withQueryParams(['unit_id' => $inactiveUnit->id])
            ->test(MappingMatrixPage::class)
            ->assertSet('data.unit_id', $fallbackUnit->id);
    }

    public function test_mapping_page_rejects_invalid_unit_from_deep_link(): void
    {
        Livewire::withQueryParams(['unit_id' => 'invalid'])
            ->test(MappingMatrixPage::class)
            ->assertSet('data.unit_id', $this->unit->id);
    }

    public function test_admin_can_create_mapping(): void
    {
        Livewire::test(MappingMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', 'nasional')
            ->call('toggleMapping', $this->bi->id, $this->unit->id);

        $this->assertDatabaseHas('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);
    }

    public function test_admin_can_remove_mapping_without_data(): void
    {
        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);

        Livewire::test(MappingMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', 'nasional')
            ->call('initialize')
            ->call('toggleMapping', $this->bi->id, $this->unit->id);

        $this->assertDatabaseMissing('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);
    }

    public function test_cannot_remove_mapping_with_daily_input(): void
    {
        $mapping = IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);
        DailyInput::withoutGlobalScopes()->create([
            'mapping_id' => $mapping->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 5,
            'denominator_value' => 10,
            'entered_by' => $this->admin->id,
        ]);

        Livewire::test(MappingMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', 'nasional')
            ->call('initialize')
            ->call('toggleMapping', $this->bi->id, $this->unit->id)
            ->assertNotified();

        $this->assertDatabaseHas('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);
    }

    public function test_matrix_not_visible_without_layer_filter(): void
    {
        Livewire::test(MappingMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', '')
            ->assertDontSee($this->indicator->judul_indikator);
    }

    public function test_admin_can_undo_mapping_toggle(): void
    {
        $this->assertDatabaseMissing('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);

        $component = Livewire::test(MappingMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', 'nasional')
            ->call('toggleMapping', $this->bi->id, $this->unit->id);

        $this->assertDatabaseHas('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);

        $component->call('undoToggleMapping', $this->bi->id, $this->unit->id);

        $this->assertDatabaseMissing('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id' => $this->unit->id,
        ]);
    }
}
