<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\BookResource\Pages\EditBook;
use App\Filament\Admin\Resources\BookResource\RelationManagers\BookIndicatorsRelationManager;
use App\Livewire\PemetaanMatrix;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Unit baru selalu dibuat nonaktif dan hanya boleh diaktifkan setelah punya
 * pemetaan di buku aktif (ADR-022). Jalur pemetaan yang hanya menawarkan unit
 * aktif membuat unit baru tidak pernah bisa dipetakan dari sana.
 */
class InactiveUnitMappingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Book $book;

    private Indicator $indicator;

    private BookIndicator $bookIndicator;

    private Unit $newUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $this->book = Book::factory()->active()->create();
        $this->indicator = Indicator::factory()->create(['layer' => 'prioritas_unit']);
        $this->bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $this->indicator->id,
            'snapshot_data' => $this->indicator->toArray(),
        ]);
        $this->newUnit = Unit::factory()->create(['name' => 'Hemodialisa', 'is_active' => false]);
    }

    public function test_matrix_offers_a_new_inactive_unit_and_maps_it(): void
    {
        Livewire::test(PemetaanMatrix::class, ['bookId' => $this->book->id])
            ->set('selectedLayer', 'prioritas_unit')
            ->call('initialize')
            ->assertSee('Hemodialisa')
            ->assertSee('Nonaktif')
            ->call('toggleMapping', $this->bookIndicator->id, $this->newUnit->id);

        $this->assertTrue($this->newUnit->fresh()->hasActiveIndicators());
    }

    public function test_kelola_unit_maps_a_new_inactive_unit(): void
    {
        Livewire::withoutLazyLoading()
            ->test(BookIndicatorsRelationManager::class, ['ownerRecord' => $this->book, 'pageClass' => EditBook::class])
            ->mountTableAction('kelolaUnit', $this->indicator)
            ->set('mountedActions.0.data.unit_ids', [(string) $this->newUnit->id])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('indicator_unit_mappings', [
            'book_indicator_id' => $this->bookIndicator->id,
            'unit_id' => $this->newUnit->id,
        ]);
    }
}
