<?php

namespace Tests\Feature\Jobs;

use App\Jobs\GeneratePdsaRecordsJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\LaporanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneratePdsaRecordsJobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Helper: set Carbon::now() to exactly the PDSA cutoff date for a given quarter.
     *
     * The job uses: cutoff = Carbon::create($evalYear, $evalMonth, 1)->addMonth()->addDays($graceDays)
     * where $evalMonth is the last month of the evaluated quarter.
     *
     * For Q1 (months Jan–Mar): evalMonth = 3, nowMonth must be 4.
     *   cutoff = Carbon::create($evalYear, 3, 1)->addMonth()->addDays($graceDays) = April 1 + graceDays
     *
     * @param int $quarter  1–4 (quarter being evaluated)
     * @param int $evalYear Year of the evaluated quarter
     * @param int $graceDays
     */
    private function setCutoffDayForPdsa(int $quarter = 1, int $evalYear = 2026, int $graceDays = 5): void
    {
        Setting::create(['key' => 'grace_period_days', 'value' => (string) $graceDays]);

        $evalMonth = match ($quarter) {
            1 => 3,
            2 => 6,
            3 => 9,
            4 => 12,
        };

        $cutoff = Carbon::create($evalYear, $evalMonth, 1)
            ->addMonth()
            ->addDays($graceDays)
            ->setTime(0, 10, 0);

        Carbon::setTestNow($cutoff);
    }

    /**
     * Helper: create an IndicatorUnitMapping with an active book.
     */
    private function createActiveMappingWithBook(): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);
    }

    public function test_creates_pdsa_record_for_tidak_tercapai_mapping(): void
    {
        // Arrange — set to exact PDSA cutoff for Q1 2026 → evaluates Jan–Mar 2026
        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);

        $mapping = $this->createActiveMappingWithBook();

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulan')
                ->once()
                ->with($mapping->id, 2026, 1)
                ->andReturn([
                    'capaian_persen'   => 83.33,
                    'status'           => 'Tidak Tercapai',
                    'bulan_dengan_data' => 3,
                ]);
        });

        // Act
        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        // Assert
        $this->assertDatabaseHas('pdsa_records', [
            'mapping_id'         => $mapping->id,
            'trigger_quarter'    => 1,
            'trigger_year_start' => 2026,
            'status'             => 'pending',
        ]);
    }

    public function test_does_not_create_record_for_tercapai_mapping(): void
    {
        // Arrange
        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);

        $mapping = $this->createActiveMappingWithBook();

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulan')
                ->once()
                ->with($mapping->id, 2026, 1)
                ->andReturn([
                    'capaian_persen'   => 100.0,
                    'status'           => 'Tercapai',
                    'bulan_dengan_data' => 3,
                ]);
        });

        // Act
        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        // Assert
        $this->assertDatabaseCount('pdsa_records', 0);
    }

    public function test_does_not_create_record_when_bulan_dengan_data_is_zero(): void
    {
        // Arrange
        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);

        $mapping = $this->createActiveMappingWithBook();

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulan')
                ->once()
                ->with($mapping->id, 2026, 1)
                ->andReturn([
                    'capaian_persen'   => null,
                    'status'           => 'Tidak Tercapai',
                    'bulan_dengan_data' => 0,
                ]);
        });

        // Act
        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        // Assert
        $this->assertDatabaseCount('pdsa_records', 0);
    }

    public function test_idempotent_running_twice_does_not_duplicate(): void
    {
        // Arrange
        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);

        $mapping = $this->createActiveMappingWithBook();

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulan')
                ->twice()
                ->with($mapping->id, 2026, 1)
                ->andReturn([
                    'capaian_persen'   => 66.67,
                    'status'           => 'Tidak Tercapai',
                    'bulan_dengan_data' => 2,
                ]);
        });

        $service = app(LaporanService::class);

        // Act — run the job twice
        app(GeneratePdsaRecordsJob::class)->handle($service);
        app(GeneratePdsaRecordsJob::class)->handle($service);

        // Assert — only one record created
        $this->assertDatabaseCount('pdsa_records', 1);
    }

    public function test_does_not_process_inactive_book_mappings(): void
    {
        // Arrange — mapping whose book is still 'draft'
        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);

        $book = Book::factory()->create(['status' => 'draft']); // not active
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $unit->id,
        ]);

        $this->mock(LaporanService::class, function ($mock) {
            // Should never be called — the job should filter out non-active books
            $mock->shouldReceive('getAgregatTriwulan')->never();
        });

        // Act
        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        // Assert
        $this->assertDatabaseCount('pdsa_records', 0);
    }
}
