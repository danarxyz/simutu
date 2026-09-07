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

class BookIndicatorSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private LaporanService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanService(new RateCalculation);
        $this->user = User::factory()->create();
        Cache::flush();
    }

    private function scaffoldMapping(array $indicatorOverrides = []): IndicatorUnitMapping
    {
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create(array_merge([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
            'numerator' => 'Numerator awal',
            'denominator' => 'Denominator awal',
        ], $indicatorOverrides));

        $book = Book::factory()->create(['year' => 2026]);

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
    }

    public function test_snapshot_data_tidak_berubah_saat_indicator_diupdate(): void
    {
        $mapping = $this->scaffoldMapping(['target_pencapaian' => 80.00]);
        $bookIndicator = $mapping->bookIndicator;

        $this->assertEquals(80.00, (float) $bookIndicator->snapshot_data['target_pencapaian']);

        $bookIndicator->indicator->update(['target_pencapaian' => 95.00]);

        $bookIndicator->refresh();
        $this->assertEquals(
            80.00,
            (float) $bookIndicator->snapshot_data['target_pencapaian'],
            'snapshot_data harus tetap 80 meski indicator.target_pencapaian diubah ke 95'
        );
    }

    public function test_snapshot_data_tidak_berubah_saat_judul_indicator_diupdate(): void
    {
        $mapping = $this->scaffoldMapping();
        $bookIndicator = $mapping->bookIndicator;

        $judulAwal = $bookIndicator->snapshot_data['judul_indikator'];

        $bookIndicator->indicator->update(['judul_indikator' => 'Judul Baru Yang Sangat Berbeda']);

        $bookIndicator->refresh();
        $this->assertEquals(
            $judulAwal,
            $bookIndicator->snapshot_data['judul_indikator'],
            'judul di snapshot harus tetap judul saat snapshot dibuat'
        );
    }

    public function test_status_tercapai_pakai_target_dari_snapshot_bukan_live_indicator(): void
    {
        // Snapshot target=80, capaian=85 → Tercapai
        $mapping = $this->scaffoldMapping(['target_pencapaian' => 80.00]);

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 85,
            'denominator_value' => 100,
        ]);

        // Admin naikkan target ke 95 (tidak update snapshot)
        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 95.00]);
        Cache::flush();

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 1);

        $this->assertEquals('Tercapai', $result['status'],
            'Harus Tercapai karena snapshot target=80 dan capaian=85. Jika Tidak Tercapai, service pakai live indicator.'
        );
    }

    public function test_status_tidak_tercapai_kalau_snapshot_target_lebih_tinggi_dari_capaian(): void
    {
        // Snapshot target=90, capaian=85 → Tidak Tercapai
        $mapping = $this->scaffoldMapping(['target_pencapaian' => 90.00]);

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $this->user->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 85,
            'denominator_value' => 100,
        ]);

        // Admin turunkan target ke 70 (live = Tercapai jika dipakai)
        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 70.00]);
        Cache::flush();

        $result = $this->service->getCapaianBulanan($mapping->id, 2026, 1);

        $this->assertEquals('Tidak Tercapai', $result['status'],
            'Harus Tidak Tercapai karena snapshot target=90 dan capaian=85. Jika Tercapai, service pakai live indicator.'
        );
    }

    public function test_snapshot_data_berisi_field_indicator_saat_snapshot_dibuat(): void
    {
        $mapping = $this->scaffoldMapping([
            'target_pencapaian' => 75.50,
            'target_type' => 'minimize',
            'numerator' => 'Jumlah insiden',
            'denominator' => 'Total hari rawat',
        ]);

        $snapshot = $mapping->bookIndicator->snapshot_data;

        $this->assertEquals(75.50, (float) $snapshot['target_pencapaian']);
        $this->assertEquals('minimize', $snapshot['target_type']);
        $this->assertEquals('Jumlah insiden', $snapshot['numerator']);
        $this->assertEquals('Total hari rawat', $snapshot['denominator']);
    }
}
