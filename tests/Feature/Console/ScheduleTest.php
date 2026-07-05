<?php

namespace Tests\Feature\Console;

use App\Jobs\GenerateAtlRecordsJob;
use App\Jobs\GeneratePdsaRecordsJob;
use App\Jobs\CheckWaScheduleJob;
use App\Jobs\CleanupExpiredExportsJob;
use App\Jobs\ExpireRevisionRequestsJob;
use App\Jobs\LockSubmissionPeriodsJob;
use App\Jobs\PollFonnteDevice;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Audit resiliensi routes/console.php: memastikan job yang menentukan integritas
 * periode input (sync, lock, generate ATL/PDSA) bisa pulih sendiri dari downtime
 * server (mati lampu, restart container) tanpa campur tangan manual admin.
 */
class ScheduleTest extends TestCase
{
    /** @return Collection<int, Event> */
    private function events(): Collection
    {
        app(Kernel::class)->bootstrap();

        return collect(app(Schedule::class)->events());
    }

    private function findByCommand(string $needle): ?Event
    {
        return $this->events()->first(
            fn (Event $event) => str_contains((string) $event->command, $needle)
        );
    }

    private function findByJobClass(string $class): ?Event
    {
        return $this->events()->first(
            fn (Event $event) => $event->description === $class
        );
    }

    /**
     * "app:sync-submission-periods" hanya dijadwalkan monthlyOn(1, '00:01'). Kalau tick
     * itu miss karena server down (mati lampu, deploy, dsb), unit tidak akan punya
     * SubmissionPeriod untuk bulan itu sama sekali, dan tidak ada tick lain bulan
     * berjalan yang bisa menyembuhkan diri karena jadwalnya cuma sekali per bulan.
     * Perbaikan yang diharapkan: jadwalkan lebih sering (mis. dailyAt) karena command
     * ini sudah idempotent (firstOrCreate per unit/book/bulan/tahun).
     */
    public function test_sync_submission_periods_schedule_can_self_heal_a_missed_run(): void
    {
        $event = $this->findByCommand('app:sync-submission-periods');

        $this->assertNotNull($event, 'Jadwal app:sync-submission-periods tidak ditemukan di routes/console.php.');

        $dayOfMonthField = explode(' ', $event->expression)[2];

        $this->assertSame(
            '*',
            $dayOfMonthField,
            "Cron 'app:sync-submission-periods' ({$event->expression}) cuma jalan di satu tanggal tetap dalam sebulan. ".
            'Kalau tick itu miss, tidak ada tick lain bulan berjalan yang bisa menyembuhkan diri.'
        );
    }

    /**
     * Job yang menentukan integritas periode belum dipasangi withoutOverlapping().
     * Kalau container scheduler pernah restart di tengah eksekusi, atau scheduler
     * di-scale ke lebih dari satu instance, job-job ini bisa berjalan dobel dan
     * mengirim notifikasi dobel ke staf unit.
     */
    public function test_period_lifecycle_jobs_are_protected_against_overlapping_runs(): void
    {
        $critical = [
            LockSubmissionPeriodsJob::class => fn () => $this->findByJobClass(LockSubmissionPeriodsJob::class),
            GenerateAtlRecordsJob::class    => fn () => $this->findByJobClass(GenerateAtlRecordsJob::class),
            GeneratePdsaRecordsJob::class   => fn () => $this->findByJobClass(GeneratePdsaRecordsJob::class),
            'app:sync-submission-periods'   => fn () => $this->findByCommand('app:sync-submission-periods'),
        ];

        foreach ($critical as $label => $resolver) {
            $event = $resolver();

            $this->assertNotNull($event, "Jadwal {$label} tidak ditemukan di routes/console.php.");
            $this->assertTrue(
                $event->withoutOverlapping,
                "{$label} belum dipasangi ->withoutOverlapping(), berisiko jalan dobel."
            );
        }
    }

    public function test_side_effectful_operational_schedules_are_protected_against_overlapping_runs(): void
    {
        $critical = [
            CheckWaScheduleJob::class        => fn () => $this->findByJobClass(CheckWaScheduleJob::class),
            CleanupExpiredExportsJob::class => fn () => $this->findByJobClass(CleanupExpiredExportsJob::class),
            PollFonnteDevice::class         => fn () => $this->findByJobClass(PollFonnteDevice::class),
            ExpireRevisionRequestsJob::class => fn () => $this->findByJobClass(ExpireRevisionRequestsJob::class),
            'activitylog:clean'             => fn () => $this->findByCommand('activitylog:clean'),
            'model:prune'                   => fn () => $this->findByCommand('model:prune'),
            'backup:clean'                  => fn () => $this->findByCommand('backup:clean'),
            'backup:run'                    => fn () => $this->findByCommand('backup:run'),
        ];

        foreach ($critical as $label => $resolver) {
            $event = $resolver();

            $this->assertNotNull($event, "Jadwal {$label} tidak ditemukan di routes/console.php.");
            $this->assertTrue(
                $event->withoutOverlapping,
                "{$label} belum dipasangi ->withoutOverlapping(), berisiko side effect dobel."
            );
        }
    }
}
