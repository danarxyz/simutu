<?php

namespace Tests\Feature\Jobs;

use App\Jobs\GeneratePdsaRecordsJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneratePdsaRecordsJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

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
    private function createActiveMappingWithBook(int $year = 2026): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create(['year' => $year]);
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
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen'   => 83.33,
                    'status'           => 'Tidak Tercapai',
                    'bulan_dengan_data' => 3,
                ]]));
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
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen'   => 100.0,
                    'status'           => 'Tercapai',
                    'bulan_dengan_data' => 3,
                ]]));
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
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen'   => null,
                    'status'           => 'Tidak Tercapai',
                    'bulan_dengan_data' => 0,
                ]]));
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
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen'   => 66.67,
                    'status'           => 'Tidak Tercapai',
                    'bulan_dengan_data' => 2,
                ]]));
        });

        $service = app(LaporanService::class);

        // Act — run the job twice
        app(GeneratePdsaRecordsJob::class)->handle($service);
        app(GeneratePdsaRecordsJob::class)->handle($service);

        // Assert — only one record created
        $this->assertDatabaseCount('pdsa_records', 1);
    }

    /**
     * Fix audit scheduler: job PDSA dulunya cuma boleh proses dalam window
     * cutoffDate..cutoffDate+3 hari. Untuk PDSA ini dulu jauh lebih riskan karena
     * cutoff-nya cuma 4x setahun (per kuartal). Batas atas window sudah dihapus
     * (lihat GeneratePdsaRecordsJob::handle) sehingga job sekarang self-healing:
     * selama masih di kuartal evaluasi yang sama, tick berikutnya yang berhasil
     * tetap memproses triwulan itu, berapa pun lama downtime-nya.
     */
    public function test_recovers_even_after_the_old_fixed_catchup_window_would_have_expired(): void
    {
        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);
        // Dulu window = cutoff .. cutoff+3. Majukan 4 hari lagi (dulu: permanen ke-skip).
        Carbon::setTestNow(Carbon::now()->addDays(4));

        $mapping = $this->createActiveMappingWithBook();

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen'    => 83.33,
                    'status'            => 'Tidak Tercapai',
                    'bulan_dengan_data' => 3,
                ]]));
        });

        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseHas('pdsa_records', [
            'mapping_id'         => $mapping->id,
            'trigger_quarter'    => 1,
            'trigger_year_start' => 2026,
        ]);
    }

    /**
     * Fix audit scheduler: karena job self-healing (tanpa batas atas window) dan
     * dijadwalkan dailyAt, job ini bisa terpanggil berkali-kali untuk kuartal yang
     * sama pada hari-hari berbeda selama sisa periode itu. firstOrCreate() sudah
     * mencegah duplikasi RECORD; fix `wasRecentlyCreated` di GeneratePdsaRecordsJob
     * memastikan notifikasi ke manajer unit juga cuma terkirim SEKALI.
     */
    public function test_repeated_daily_runs_within_the_catchup_window_do_not_resend_notifications(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->setCutoffDayForPdsa(quarter: 1, evalYear: 2026);
        $mapping = $this->createActiveMappingWithBook();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($mapping->unit_id);

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen'    => 66.67,
                    'status'            => 'Tidak Tercapai',
                    'bulan_dengan_data' => 2,
                ]]));
        });

        $service = app(LaporanService::class);

        // Hari pertama dalam window (cutoff).
        app(GeneratePdsaRecordsJob::class)->handle($service);

        // Cron berikutnya, masih dalam window yang sama (cutoff+1).
        Carbon::setTestNow(Carbon::now()->addDay());
        app(GeneratePdsaRecordsJob::class)->handle($service);

        $this->assertDatabaseCount('pdsa_records', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_recovers_quarterly_backlog_after_crossing_into_a_later_month(): void
    {
        Setting::create(['key' => 'grace_period_days', 'value' => '5']);
        Carbon::setTestNow(Carbon::create(2026, 5, 15, 0, 15));

        $mapping = $this->createActiveMappingWithBook(2026);

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getAgregatTriwulanBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => [
                    'capaian_persen' => 66.67,
                    'status' => 'Tidak Tercapai',
                    'bulan_dengan_data' => 3,
                ]]));
        });

        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseHas('pdsa_records', [
            'mapping_id' => $mapping->id,
            'trigger_quarter' => 1,
            'trigger_year_start' => 2026,
        ]);
        $this->assertDatabaseHas('scheduled_job_runs', [
            'job_name' => 'generate_pdsa_records',
            'period_key' => '2026-Q1',
            'status' => 'success',
            'records_created' => 1,
        ]);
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
            $mock->shouldReceive('getAgregatTriwulanBulk')->never();
        });

        // Act
        app(GeneratePdsaRecordsJob::class)->handle(app(LaporanService::class));

        // Assert
        $this->assertDatabaseCount('pdsa_records', 0);
    }
}
