<?php

namespace Tests\Feature;

use App\Enums\ExportStatus;
use App\Jobs\ExportKamusPdfJob;
use App\Livewire\KamusRsComposer;
use App\Livewire\KamusUnitComposer;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\KamusService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class KamusComposerCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->book = Book::factory()->create(['status' => 'active']);
    }

    public function test_terbitkan_diblokir_jika_export_buku_sedang_berjalan(): void
    {
        Queue::fake();

        Export::factory()->create([
            'user_id' => $this->admin->id,
            'type' => 'kamus_unit',
            'status' => ExportStatus::Processing,
            'filters' => ['book_id' => $this->book->id],
        ]);

        Livewire::actingAs($this->admin)
            ->test(KamusRsComposer::class, ['bookId' => $this->book->id])
            ->call('terbitkan');

        $this->assertDatabaseCount('exports', 1);
        Queue::assertNotPushed(ExportKamusPdfJob::class);
    }

    public function test_kamus_unit_hanya_menawarkan_unit_aktif_yang_dipetakan_ke_buku(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        Unit::factory()->create(['name' => 'ICU', 'is_active' => true]);
        $inactiveUnit = Unit::factory()->create(['name' => 'Farmasi', 'is_active' => false]);

        $this->mapIndicatorToUnit($this->book, $mappedUnit);
        $this->mapIndicatorToUnit($this->book, $inactiveUnit);

        $units = app(KamusService::class)->getMappedUnits($this->book);

        $this->assertSame([$mappedUnit->id], $units->pluck('id')->all());
    }

    public function test_kamus_unit_mount_memakai_unit_route_yang_valid(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->assertSet('selectedUnitId', $mappedUnit->id)
            ->assertSee('IGD');
    }

    public function test_kamus_unit_data_tidak_menampilkan_indikator_unit_lain(): void
    {
        $targetUnit = Unit::factory()->create(['is_active' => true]);
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $targetIndicator = $this->mapIndicatorToUnit($this->book, $targetUnit, ['layer' => 'unit']);
        $otherIndicator = $this->mapIndicatorToUnit($this->book, $otherUnit, ['layer' => 'unit']);

        $data = app(KamusService::class)->buildUnitData($this->book, $targetUnit);

        $this->assertTrue($data['unit_indicators']->contains('id', $targetIndicator->id));
        $this->assertFalse($data['unit_indicators']->contains('id', $otherIndicator->id));
    }

    /**
     * @param  array<string, mixed>  $indicatorAttributes
     */
    private function mapIndicatorToUnit(Book $book, Unit $unit, array $indicatorAttributes = []): Indicator
    {
        $indicator = Indicator::factory()->create($indicatorAttributes);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        return $indicator;
    }
}
