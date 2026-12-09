<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\LaporanRS\LaporanInm;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\TestCase;

/** Periode ekspor laporan RS harus sama dengan yang tampil di layar. */
class LaporanRsExportPeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);
        $indicator = Indicator::factory()->create(['layer' => 'nasional']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->fresh()->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => Unit::factory()->create()->id,
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    /** @return array<string, array{0: string, 1: string, 2: class-string}> */
    public static function formats(): array
    {
        return [
            'pdf' => ['export_pdf', 'laporan_rs_pdf', ExportLaporanPdfJob::class],
            'excel' => ['export_excel', 'laporan_rs_excel', ExportLaporanExcelJob::class],
        ];
    }

    #[DataProvider('formats')]
    public function test_ekspor_memakai_periode_yang_tampil(string $action, string $type, string $job): void
    {
        $page = Livewire::test(LaporanInm::class)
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
        $this->assertSame('nasional', $export->filters['layer_filter']);

        Queue::assertPushed($job, function (object $pushed): bool {
            $filters = (new ReflectionProperty($pushed, 'filters'))->getValue($pushed);

            return (int) $filters['dinamis'] === 1;
        });
    }
}
