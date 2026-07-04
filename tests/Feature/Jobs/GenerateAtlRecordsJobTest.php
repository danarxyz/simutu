<?php

namespace Tests\Feature\Jobs;

use App\Jobs\GenerateAtlRecordsJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\ScheduledJobRun;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateAtlRecordsJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function createActiveMapping(?int $year = null): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create([
            'year' => $year ?? (now()->month === 1 ? now()->year - 1 : now()->year),
        ]);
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
        $this->markPreviousAtlPeriodsSuccessful();
    }

    private function markPreviousAtlPeriodsSuccessful(): void
    {
        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear = now()->month === 1 ? now()->year - 1 : now()->year;

        for ($month = 1; $month < $evalMonth; $month++) {
            ScheduledJobRun::create([
                'job_name' => 'generate_atl_records',
                'period_type' => 'monthly',
                'period_month' => $month,
                'period_year' => $evalYear,
                'period_key' => sprintf('%04d-%02d', $evalYear, $month),
                'status' => 'success',
                'started_at' => now(),
                'finished_at' => now(),
            ]);
        }
    }

    public function test_creates_atl_record_for_tidak_tercapai_on_cutoff_day(): void
    {
        $this->setCutoffDay(5);

        $mapping = $this->createActiveMapping();

        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear  = now()->month === 1 ? now()->year - 1 : now()->year;

        $this->mock(LaporanService::class, function ($mock) use ($mapping, $evalYear, $evalMonth) {
            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], $evalYear, $evalMonth)
                ->andReturn(collect([$mapping->id => ['status' => 'Tidak Tercapai', 'capaian_persen' => 70.0]]));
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
            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], $evalYear, $evalMonth)
                ->andReturn(collect([$mapping->id => ['status' => 'Tercapai', 'capaian_persen' => 100.0]]));
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseCount('atl_records', 0);
    }

    public function test_does_not_run_on_wrong_day(): void
    {
        Setting::create(['key' => 'grace_period_days', 'value' => '5']);
        // Grace = 5 → cutoff = 6th. Set to 5th (wrong day).
        Carbon::setTestNow(Carbon::now()->startOfMonth()->addDays(4)->setTime(0, 10, 0));
        $this->markPreviousAtlPeriodsSuccessful();

        $this->createActiveMapping();

        $this->mock(LaporanService::class, function ($mock) {
            $mock->shouldReceive('getCapaianBulananBulk')->never();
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
            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], $evalYear, $evalMonth)
                ->andReturn(collect([$mapping->id => ['status' => 'Tidak Tercapai', 'capaian_persen' => 55.0]]));
        });

        $service = app(LaporanService::class);
        app(GenerateAtlRecordsJob::class)->handle($service);
        app(GenerateAtlRecordsJob::class)->handle($service);

        $this->assertDatabaseCount('atl_records', 1);
    }

    /**
     * Fix audit scheduler: job dulunya cuma boleh proses dalam window cutoffDate..
     * cutoffDate+3 hari. Kalau downtime server (mati lampu, restart container)
     * menutupi seluruh window itu, generate ATL bulan tsb hilang permanen. Batas
     * atas window sudah dihapus (lihat GenerateAtlRecordsJob::handle) sehingga job
     * sekarang self-healing: berapa pun lama downtime-nya, selama masih di bulan
     * yang sama, tick berikutnya yang berhasil tetap memproses evalMonth itu.
     */
    public function test_recovers_even_after_the_old_fixed_catchup_window_would_have_expired(): void
    {
        $this->setCutoffDay(5);
        // Dulu window = cutoff .. cutoff+3. Majukan 4 hari lagi (dulu: permanen ke-skip).
        Carbon::setTestNow(Carbon::now()->addDays(4));

        $mapping = $this->createActiveMapping();

        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear  = now()->month === 1 ? now()->year - 1 : now()->year;

        $this->mock(LaporanService::class, function ($mock) use ($mapping, $evalYear, $evalMonth) {
            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], $evalYear, $evalMonth)
                ->andReturn(collect([$mapping->id => ['status' => 'Tidak Tercapai', 'capaian_persen' => 70.0]]));
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseHas('atl_records', [
            'mapping_id'   => $mapping->id,
            'period_month' => $evalMonth,
            'period_year'  => $evalYear,
        ]);
    }

    /**
     * Fix audit scheduler: karena job self-healing (tanpa batas atas window) dan
     * dijadwalkan dailyAt, job ini bisa terpanggil berkali-kali untuk evalMonth yang
     * sama pada hari-hari berbeda selama sisa bulan itu. firstOrCreate() sudah
     * mencegah duplikasi RECORD; fix `wasRecentlyCreated` di GenerateAtlRecordsJob
     * memastikan notifikasi ke manajer unit juga cuma terkirim SEKALI, bukan tiap
     * hari job berhasil menemukan mapping yang sama "Tidak Tercapai".
     */
    public function test_repeated_daily_runs_within_the_catchup_window_do_not_resend_notifications(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->setCutoffDay(5);
        $mapping = $this->createActiveMapping();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($mapping->unit_id);

        $evalMonth = now()->month === 1 ? 12 : now()->month - 1;
        $evalYear  = now()->month === 1 ? now()->year - 1 : now()->year;

        $this->mock(LaporanService::class, function ($mock) use ($mapping, $evalYear, $evalMonth) {
            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], $evalYear, $evalMonth)
                ->andReturn(collect([$mapping->id => ['status' => 'Tidak Tercapai', 'capaian_persen' => 70.0]]));
        });

        $service = app(LaporanService::class);

        // Hari pertama dalam window (cutoff).
        app(GenerateAtlRecordsJob::class)->handle($service);

        // Cron berikutnya, masih dalam window yang sama (cutoff+1).
        Carbon::setTestNow(Carbon::now()->addDay());
        app(GenerateAtlRecordsJob::class)->handle($service);

        $this->assertDatabaseCount('atl_records', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_recovers_monthly_backlog_after_crossing_into_a_later_month(): void
    {
        Setting::create(['key' => 'grace_period_days', 'value' => '5']);
        Carbon::setTestNow(Carbon::create(2026, 3, 10, 0, 10));

        $mapping = $this->createActiveMapping(2026);

        $this->mock(LaporanService::class, function ($mock) use ($mapping) {
            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], 2026, 1)
                ->andReturn(collect([$mapping->id => ['status' => 'Tidak Tercapai', 'capaian_persen' => 70.0]]));

            $mock->shouldReceive('getCapaianBulananBulk')
                ->once()
                ->with([$mapping->id], 2026, 2)
                ->andReturn(collect([$mapping->id => ['status' => 'Tercapai', 'capaian_persen' => 100.0]]));
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseHas('atl_records', [
            'mapping_id' => $mapping->id,
            'period_month' => 1,
            'period_year' => 2026,
        ]);
        $this->assertDatabaseHas('scheduled_job_runs', [
            'job_name' => 'generate_atl_records',
            'period_key' => '2026-01',
            'status' => 'success',
            'records_created' => 1,
        ]);
        $this->assertDatabaseHas('scheduled_job_runs', [
            'job_name' => 'generate_atl_records',
            'period_key' => '2026-02',
            'status' => 'success',
            'records_created' => 0,
        ]);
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
            $mock->shouldReceive('getCapaianBulananBulk')->never();
        });

        app(GenerateAtlRecordsJob::class)->handle(app(LaporanService::class));

        $this->assertDatabaseCount('atl_records', 0);
    }
}
