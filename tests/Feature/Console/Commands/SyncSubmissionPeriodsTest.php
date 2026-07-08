<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncSubmissionPeriodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_submission_periods_for_units_with_active_mappings()
    {
        // Arrange
        $book = Book::factory()->create(['status' => 'active', 'year' => now()->year]);
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
        
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['target' => 100], // minimal valid JSON
        ]);

        // IndicatorUnitMappingObserver (ADR-022) already creates the period on save,
        // so this command's job is to be a safe, idempotent no-op re-run, not a first creation.
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        // Act
        $this->artisan('app:sync-submission-periods')->assertSuccessful();

        // Assert after
        $this->assertDatabaseCount('submission_periods', 1);
        $this->assertDatabaseHas('submission_periods', [
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_open' => true,
        ]);
    }

    public function test_it_does_not_create_submission_periods_for_units_without_mappings()
    {
        // Arrange
        $book = Book::factory()->create(['status' => 'active', 'year' => now()->year]);
        $unitWithMapping = Unit::factory()->create();
        $unitWithoutMapping = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
        
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['target' => 100],
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unitWithMapping->id,
        ]);

        // Act
        $this->artisan('app:sync-submission-periods')->assertSuccessful();

        // Assert
        $this->assertDatabaseCount('submission_periods', 1);
        $this->assertDatabaseHas('submission_periods', [
            'unit_id' => $unitWithMapping->id,
        ]);
        $this->assertDatabaseMissing('submission_periods', [
            'unit_id' => $unitWithoutMapping->id,
        ]);
    }

    /**
     * Command ini pakai now()->month/now()->year, jadi TIDAK peduli tanggal berapa
     * saat dijalankan. Ini membuktikan bahwa kalau jadwalnya diubah dari
     * monthlyOn(1, '00:01') jadi lebih sering (mis. dailyAt), command tetap
     * menghasilkan periode yang benar untuk bulan berjalan kapan pun tick
     * berhasil jalan — tick harian berikutnya otomatis menyembuhkan diri kalau
     * tick tanggal 1 terlewat karena downtime server.
     */
    public function test_running_late_in_the_month_still_creates_the_current_month_period(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfMonth()->addDays(14));

        $book = Book::factory()->create(['status' => 'active', 'year' => now()->year]);
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => ['target' => 100],
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        $this->artisan('app:sync-submission-periods')->assertSuccessful();

        $this->assertDatabaseHas('submission_periods', [
            'book_id'      => $book->id,
            'unit_id'      => $unit->id,
            'period_month' => now()->month,
            'period_year'  => now()->year,
        ]);
    }

    /**
     * Batas residual command: jadwal harian menyembuhkan tick tanggal 1 yang miss,
     * tapi command ini tetap hanya membuat periode untuk bulan berjalan. Kalau server
     * down satu bulan penuh, tick pertama bulan berikutnya tidak membackfill bulan
     * yang seluruhnya terlewat.
     */
    public function test_a_fully_skipped_month_is_never_backfilled_by_the_next_run(): void
    {
        $book = Book::factory()->create(['status' => 'active', 'year' => 2026]);
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => ['target' => 100],
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        // Simulasi: tick 1 Juni tidak pernah jalan (server down). Server baru
        // hidup lagi dan tick berikutnya yang berhasil adalah 1 Juli.
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 0, 1));
        $this->artisan('app:sync-submission-periods')->assertSuccessful();

        $this->assertDatabaseHas('submission_periods', [
            'unit_id'      => $unit->id,
            'period_month' => 7,
            'period_year'  => 2026,
        ]);

        // Periode Juni tidak pernah dibuat, tidak ada mekanisme yang menciptakannya
        // secara retroaktif.
        $this->assertDatabaseMissing('submission_periods', [
            'unit_id'      => $unit->id,
            'period_month' => 6,
            'period_year'  => 2026,
        ]);
    }
}
