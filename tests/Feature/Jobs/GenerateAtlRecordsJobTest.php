<?php

namespace Tests\Feature\Jobs;

use App\Jobs\GenerateAtlRecordsJob;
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

class GenerateAtlRecordsJobTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveMapping(): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();

        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id'           => $unit->id,
        ]);
    }

    private function setCutoffDay(int $graceDays = 5): void
    {
        Setting::create(['key' => 'grace_period_days', 'value' => (string) $graceDays]);

        // Cutoff = 1st of current month + grace days (evaluating previous month)
        $cutoff = Carbon::now()->startOfMonth()->addDays($graceDays);
        Carbon::setTestNow($cutoff->setTime(0, 10, 0));
    }

    public function test_creates_atl_record_for_tidak_tercapai_on_cutoff_day(): void
    {
        $this->setCutoffDay(5);

        $mapping = $this->createActiveMapping();

        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear  = now()->month === 1 ? now()->year - 1 : now()->year;

        $this->mock(LaporanService::class, function ($mock) use ($mapping, $evalYear, $evalMonth) {
            $mock->shouldReceive('getCapaianBulanan')
                ->once()
                ->with($mapping->id, $evalYear, $evalMonth)
                ->andReturn(['status' => 'Tidak Tercapai', 'capaian_persen' => 70.0]);
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseHas('atl_records', [
            'mapping_id'   => $mapping->id,
            'period_month' => $evalMonth,
            'period_year'  => $evalYear,
            'status'       => 'pending',
        ]);
    }

    public function test_does_not_create_for_tercapai(): void
    {
        $this->setCutoffDay(5);

        $mapping = $this->createActiveMapping();

        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear  = now()->month === 1 ? now()->year - 1 : now()->year;

        $this->mock(LaporanService::class, function ($mock) use ($mapping, $evalYear, $evalMonth) {
            $mock->shouldReceive('getCapaianBulanan')
                ->once()
                ->with($mapping->id, $evalYear, $evalMonth)
                ->andReturn(['status' => 'Tercapai', 'capaian_persen' => 100.0]);
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseCount('atl_records', 0);
    }

    public function test_does_not_run_on_wrong_day(): void
    {
        Setting::create(['key' => 'grace_period_days', 'value' => '5']);
        // Grace = 5 → cutoff = 6th. Set to 5th (wrong day).
        Carbon::setTestNow(Carbon::now()->startOfMonth()->addDays(4)->setTime(0, 10, 0));

        $this->createActiveMapping();

        $this->mock(LaporanService::class, function ($mock) {
            $mock->shouldReceive('getCapaianBulanan')->never();
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseCount('atl_records', 0);
    }

    public function test_idempotent_double_run_no_duplicate(): void
    {
        $this->setCutoffDay(5);

        $mapping = $this->createActiveMapping();

        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear  = now()->month === 1 ? now()->year - 1 : now()->year;

        $this->mock(LaporanService::class, function ($mock) use ($mapping, $evalYear, $evalMonth) {
            $mock->shouldReceive('getCapaianBulanan')
                ->twice()
                ->with($mapping->id, $evalYear, $evalMonth)
                ->andReturn(['status' => 'Tidak Tercapai', 'capaian_persen' => 55.0]);
        });

        $service = app(LaporanService::class);
        app(GenerateAtlRecordsJob::class)->handle($service);
        app(GenerateAtlRecordsJob::class)->handle($service);

        $this->assertDatabaseCount('atl_records', 1);
    }

    public function test_skips_inactive_book_mappings(): void
    {
        $this->setCutoffDay(5);

        $book = Book::factory()->create(['status' => 'draft']);
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();

        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id'           => $unit->id,
        ]);

        $this->mock(LaporanService::class, function ($mock) {
            $mock->shouldReceive('getCapaianBulanan')->never();
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseCount('atl_records', 0);
    }
}
