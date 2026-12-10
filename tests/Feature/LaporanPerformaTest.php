<?php

namespace Tests\Feature;

use App\Enums\RecordStatus;
use App\Filament\Admin\Pages\LaporanRS\LaporanInm;
use App\Filament\Unit\Pages\LaporanUnit;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Export;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pengunci optimasi laporan: angka, scope unit, dan ekspor tetap sama, sementara
 * jumlah query tidak bertambah mengikuti jumlah indikator.
 */
class LaporanPerformaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Book $book;

    private Unit $unitA;

    private Unit $unitB;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake();

        $this->book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);
        $this->unitA = Unit::factory()->create(['name' => 'Unit A']);
        $this->unitB = Unit::factory()->create(['name' => 'Unit B']);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($this->unitA);

        $this->flushCaches();
    }

    public function test_angka_bulk_sama_persis_dengan_jalur_satuan(): void
    {
        $mappings = [
            ...$this->indicatorWithInputs('persentase', 80, 'maximize'),
            ...$this->indicatorWithInputs('jumlah_kejadian', 3, 'minimize'),
            ...$this->indicatorWithInputs('permil', 5, 'minimize', withSnapshot: false),
        ];
        $ids = array_map(fn (IndicatorUnitMapping $m) => $m->id, $mappings);
        $service = app(LaporanService::class);

        foreach ([1, 2, 3, 4] as $bulan) {
            $satuan = [];
            foreach ($ids as $id) {
                $this->flushCaches();
                $satuan[$id] = $service->getCapaianBulanan($id, 2026, $bulan);
            }

            $this->flushCaches();
            $dingin = $service->getCapaianBulananBulk($ids, 2026, $bulan);
            $hangat = $service->getCapaianBulananBulk($ids, 2026, $bulan);

            foreach ($ids as $id) {
                $this->assertSame($satuan[$id], $dingin[$id], "bulan {$bulan}, mapping {$id} (cache dingin)");
                $this->assertSame($satuan[$id], $hangat[$id], "bulan {$bulan}, mapping {$id} (cache hangat)");
            }
        }
    }

    public function test_agregat_triwulan_bulk_sama_dengan_jalur_satuan(): void
    {
        $mappings = [
            ...$this->indicatorWithInputs('persentase', 80, 'maximize'),
            ...$this->indicatorWithInputs('jumlah_kejadian', 3, 'minimize'),
        ];
        $ids = array_map(fn (IndicatorUnitMapping $m) => $m->id, $mappings);
        $service = app(LaporanService::class);

        $satuan = [];
        foreach ($ids as $id) {
            $this->flushCaches();
            $satuan[$id] = $service->getAgregatTriwulan($id, 2026, 1);
        }

        $this->flushCaches();

        $this->assertSame($satuan, $service->getAgregatTriwulanBulk($ids, 2026, 1)->all());
    }

    public function test_bulk_memakai_snapshot_buku_bukan_indikator_terbaru(): void
    {
        [$mapping] = $this->indicatorWithInputs('persentase', 80, 'maximize');
        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 10]);
        $this->flushCaches();

        $capaian = app(LaporanService::class)->getCapaianBulananBulk([$mapping->id], 2026, 1)[$mapping->id];

        // 70% terhadap target snapshot 80, bukan terhadap target terbaru 10.
        $this->assertSame(70.0, $capaian['capaian_persen']);
        $this->assertSame('Tidak Tercapai', $capaian['status']);
    }

    public function test_jumlah_query_laporan_rs_tidak_bertambah_mengikuti_jumlah_indikator(): void
    {
        $filters = ['tampilan_periode' => 'tahunan', 'dinamis' => null, 'tahun' => 2026];
        $this->actingAs($this->admin);

        $this->indicatorWithInputs('persentase', 80, 'maximize');
        $sedikit = $this->countColdQueries(fn () => app(LaporanService::class)->buildRsData($filters, 'nasional'));

        for ($i = 0; $i < 5; $i++) {
            $this->indicatorWithInputs('persentase', 80, 'maximize');
        }
        $banyak = $this->countColdQueries(fn () => app(LaporanService::class)->buildRsData($filters, 'nasional'));

        $this->assertSame($sedikit, $banyak);
    }

    public function test_jumlah_query_laporan_unit_tidak_bertambah_mengikuti_jumlah_indikator(): void
    {
        $this->indicatorWithInputs('persentase', 80, 'maximize');
        $sedikit = $this->countUnitSubmitQueries();

        for ($i = 0; $i < 5; $i++) {
            $this->indicatorWithInputs('persentase', 80, 'maximize');
        }
        $banyak = $this->countUnitSubmitQueries();

        $this->assertSame($sedikit, $banyak);
    }

    public function test_laporan_unit_hanya_memuat_unit_sendiri_dan_status_atl_tetap_segar(): void
    {
        [$milikA, $milikB] = $this->indicatorWithInputs('persentase', 80, 'maximize');
        $record = $this->atl($milikA, 1, RecordStatus::Submitted);
        $this->atl($milikB, 1, RecordStatus::Returned);

        $component = $this->unitReport()->call('submit');

        $this->assertSame([$milikA->id], array_column($component->get('tableData'), 'mapping_id'));
        $component->assertViewHas('atlStatuses', fn (array $s) => $s === [$milikA->id => [1 => RecordStatus::Submitted]]);

        $record->update(['status' => RecordStatus::Reviewed]);

        $component->call('$refresh')
            ->assertViewHas('atlStatuses', fn (array $s) => $s[$milikA->id][1] === RecordStatus::Reviewed);
    }

    public function test_baris_laporan_rs_tidak_ikut_di_snapshot_dan_filter_terpasang_terkunci(): void
    {
        $this->indicatorWithInputs('persentase', 80, 'maximize');
        $component = $this->rsReport('triwulan', 1)->call('submit');

        $this->assertArrayNotHasKey('tableData', $component->snapshot['data']);
        $this->assertCount(1, $component->get('tableData'));

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('appliedFilters', ['tampilan_periode' => 'tahunan', 'tahun' => 2026]);
    }

    public function test_laporan_rs_tetap_memakai_filter_terakhir_sampai_ditampilkan_lagi(): void
    {
        $this->indicatorWithInputs('persentase', 80, 'maximize');
        $component = $this->rsReport('triwulan', 1)->call('submit');

        $component->set('data.tampilan_periode', 'tahunan')
            ->assertSet('filtersDirty', true);
        $this->assertSame([1, 2, 3], array_keys($component->get('tableData')[0]['data_bulanan']));

        $component->call('submit');
        $this->assertSame(range(1, 12), array_keys($component->get('tableData')[0]['data_bulanan']));
    }

    public function test_data_grafik_di_halaman_sama_dengan_baris_laporan(): void
    {
        $this->indicatorWithInputs('persentase', 80, 'maximize');
        $component = $this->rsReport('triwulan', 1)->call('submit');
        $row = $component->get('tableData')[0];
        $html = $component->html();

        // Batang capaian vs target digambar di server dari baris yang sama dengan tabel.
        $this->assertSame(1, preg_match('/aria-label="Capaian akumulasi dibanding target per indikator">(.*?)<\/ul>/s', $html, $bar));
        $this->assertStringContainsString(e($row['judul']), $bar[1]);
        $this->assertStringContainsString(e($row['akumulasi_label']), $bar[1]);
        $this->assertStringContainsString(e($row['target_label']), $bar[1]);
        $this->assertStringContainsString('width: '.max(0, min(100, (float) $row['akumulasi_capaian'])).'%', $bar[1]);

        $this->assertSame(1, preg_match('/data-trend="([^"]*)"/', $html, $trend));
        $trend = json_decode(html_entity_decode($trend[1], ENT_QUOTES), true);
        $this->assertEquals(array_column($row['data_bulanan'], 'capaian_persen'), $trend['data']);

        $this->assertStringContainsString('window.simutuRsBarChart', file_get_contents(
            resource_path('views/filament/admin/pages/partials/laporan-rs-charts.blade.php')
        ));
    }

    public function test_isi_ekspor_rs_sama_dengan_yang_tampil_di_halaman(): void
    {
        $this->indicatorWithInputs('persentase', 80, 'maximize');
        $this->indicatorWithInputs('jumlah_kejadian', 3, 'minimize');
        $component = $this->rsReport('triwulan', 1)->call('submit');
        $tampil = $component->get('tableData');

        $component->callAction('export_excel');

        $export = Export::sole();
        $this->assertSame('laporan_rs_excel', $export->type);
        $this->assertEquals($tampil, app(LaporanService::class)->buildCanonicalReportData($export)['tableData']);
    }

    /**
     * Satu indikator nasional yang dipetakan ke Unit A dan Unit B, berisi data
     * sintetis termasuk baris tanpa pasien dan bulan tanpa data.
     *
     * @return array{0: IndicatorUnitMapping, 1: IndicatorUnitMapping}
     */
    private function indicatorWithInputs(string $satuan, float $target, string $targetType, bool $withSnapshot = true): array
    {
        $indicator = Indicator::factory()->create([
            'layer' => 'nasional',
            'satuan_pengukur' => $satuan,
            'target_pencapaian' => $target,
            'target_type' => $targetType,
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $withSnapshot ? $indicator->fresh()->toArray() : [],
        ]);
        $absolute = $satuan === 'jumlah_kejadian';

        $mappings = [];
        foreach ([[$this->unitA, 70], [$this->unitB, 90]] as [$unit, $n]) {
            $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);
            // Januari terisi, Februari hanya "tidak ada pasien", Maret terisi, April kosong.
            foreach ([['2026-01-10', $absolute ? 2 : $n, 100], ['2026-02-10', 0, 0], ['2026-03-10', $absolute ? 1 : $n + 5, 100]] as [$date, $num, $den]) {
                DailyInput::create([
                    'mapping_id' => $mapping->id,
                    'entered_by' => $this->admin->id,
                    'input_date' => $date,
                    'numerator_value' => $num,
                    'denominator_value' => $absolute ? null : $den,
                ]);
            }
            $mappings[] = $mapping;
        }

        return $mappings;
    }

    private function atl(IndicatorUnitMapping $mapping, int $month, RecordStatus $status): AtlRecord
    {
        return AtlRecord::create([
            'mapping_id' => $mapping->id,
            'period_month' => $month,
            'period_year' => 2026,
            'root_cause' => 'uji',
            'action_plan' => 'uji',
            'status' => $status,
        ]);
    }

    private function rsReport(string $periode, ?int $dinamis)
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');

        return Livewire::test(LaporanInm::class)
            ->set('data.tampilan_periode', $periode)
            ->set('data.dinamis', $dinamis)
            ->set('data.tahun', 2026);
    }

    private function unitReport()
    {
        $this->actingAs($this->manager->fresh());
        Filament::setCurrentPanel('unit');

        return Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unitA->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026);
    }

    private function countUnitSubmitQueries(): int
    {
        $component = $this->unitReport();

        return $this->countColdQueries(fn () => $component->call('submit'));
    }

    private function countColdQueries(callable $work): int
    {
        $this->flushCaches();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function flushCaches(): void
    {
        Cache::flush();
        Cache::store('redis')->flush();
    }
}
