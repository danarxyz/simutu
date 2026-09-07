<?php

namespace Tests\Feature\Principles;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LaporanServiceSsotTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;

    private Unit $unit;

    private Indicator $indicator;

    private BookIndicator $bookIndicator;

    private IndicatorUnitMapping $mapping;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();

        $this->unit = Unit::factory()->create();
        $this->indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
            'numerator' => 'Numerator snapshot',
            'denominator' => 'Denominator snapshot',
        ]);
        $book = Book::factory()->create(['year' => 2026]);

        $this->bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $this->indicator->id,
            'snapshot_data' => $this->indicator->toArray(),
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $this->bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);

        Cache::flush();
    }

    private function filters(string $periode = 'tahunan', int $dinamis = 1): array
    {
        return [
            'unit_id' => $this->unit->id,
            'tahun' => 2026,
            'tampilan_periode' => $periode,
            'dinamis' => $dinamis,
        ];
    }

    public function test_build_unit_data_pakai_numerator_denominator_dari_snapshot(): void
    {
        $this->indicator->update([
            'numerator' => 'Numerator baru (tidak boleh muncul di laporan)',
            'denominator' => 'Denominator baru (tidak boleh muncul di laporan)',
        ]);
        Cache::flush();

        [, $tableData] = $this->service->buildUnitData($this->filters('tahunan'));

        $this->assertCount(1, $tableData);
        $row = $tableData[0];

        $this->assertEquals('Numerator snapshot', $row['numerator_desc'],
            'numerator_desc harus dari snapshot, bukan live indicator'
        );
        $this->assertEquals('Denominator snapshot', $row['denominator_desc'],
            'denominator_desc harus dari snapshot, bukan live indicator'
        );
    }

    public function test_build_unit_data_pakai_target_dari_snapshot_untuk_target_label(): void
    {
        // Snapshot target=80, maximize → label harus mengandung "80" dan "≥"
        [, $tableData] = $this->service->buildUnitData($this->filters('tahunan'));

        $this->assertCount(1, $tableData);
        $this->assertStringContainsString('80', $tableData[0]['target_label']);
        $this->assertStringContainsString('≥', $tableData[0]['target_label']);

        // Ubah live indicator ke 95 → label TETAP 80
        $this->indicator->update(['target_pencapaian' => 95.00]);
        Cache::flush();

        [, $tableData] = $this->service->buildUnitData($this->filters('tahunan'));
        $this->assertStringContainsString('80', $tableData[0]['target_label'],
            'target_label harus tetap 80 meski live indicator diubah ke 95'
        );
        $this->assertStringNotContainsString('95', $tableData[0]['target_label']);
    }

    public function test_akumulasi_capaian_dihitung_dari_total_n_dibagi_total_d(): void
    {
        // Januari: N=10, D=20 → 50%
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 10,
            'denominator_value' => 20,
        ]);
        // Februari: N=30, D=40 → 75%
        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-02-10',
            'numerator_value' => 30,
            'denominator_value' => 40,
        ]);
        Cache::flush();

        // Akumulasi benar = 40/60*100 = 66.67, BUKAN avg bulanan (50+75)/2 = 62.5
        // triwulan Q1 = Jan-Mar, March tidak ada data → hanya Jan+Feb terhitung
        [, $tableData] = $this->service->buildUnitData($this->filters('triwulan', 1));

        $row = $tableData[0];
        $this->assertEquals(40.0, $row['total_n']);
        $this->assertEquals(60.0, $row['total_d']);
        $this->assertEqualsWithDelta(66.67, $row['akumulasi_capaian'], 0.01,
            'Akumulasi harus 40/60*100=66.67, bukan avg bulanan 62.5'
        );
    }
}
