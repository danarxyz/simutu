<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\LaporanUnit;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\TestCase;

/** Ekspor laporan unit memakai filter yang sedang tampil, bukan isian form terbaru. */
class LaporanUnitExportFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();

        $this->unit = Unit::factory()->create();
        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);
        $indicator = Indicator::factory()->create(['layer' => 'unit']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->fresh()->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($this->unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');
    }

    /** @return array<string, array{0: string, 1: string, 2: class-string}> */
    public static function formats(): array
    {
        return [
            'pdf' => ['export_pdf', 'laporan_unit_pdf', ExportLaporanPdfJob::class],
            'excel' => ['export_excel', 'laporan_unit_excel', ExportLaporanExcelJob::class],
        ];
    }

    #[DataProvider('formats')]
    public function test_ekspor_memakai_periode_yang_tampil(string $action, string $type, string $job): void
    {
        $page = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        // Form berubah tanpa menekan Tampilkan; filtersDirty bisa dikembalikan dari browser.
        $page->set('data.dinamis', 3)
            ->set('filtersDirty', false)
            ->callAction($action);

        $export = Export::sole();
        $this->assertSame($type, $export->type);
        $this->assertSame('triwulan', $export->filters['tampilan_periode']);
        $this->assertEquals(1, $export->filters['dinamis']);
        $this->assertEquals(2026, $export->filters['tahun']);
        $this->assertEquals($this->unit->id, $export->filters['unit_id']);

        Queue::assertPushed($job, function (object $pushed): bool {
            $filters = (new ReflectionProperty($pushed, 'filters'))->getValue($pushed);

            return (int) $filters['dinamis'] === 1 && (int) $filters['unit_id'] === $this->unit->id;
        });
    }

    #[DataProvider('formats')]
    public function test_ekspor_tanpa_tampilkan_tidak_membuat_ekspor(string $action, string $type, string $job): void
    {
        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->set('filtersDirty', false)
            ->callAction($action);

        $this->assertSame(0, Export::count());
        Queue::assertNothingPushed();
    }

    public function test_filter_yang_diterapkan_tidak_bisa_diubah_dari_browser(): void
    {
        $page = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $page->set('appliedFilters', ['unit_id' => 999]);
    }
}
