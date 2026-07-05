<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Models\ScheduledJobRun;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Shared idempotency/bookkeeping for scheduled record-generation jobs
 * (GenerateAtlRecordsJob, GeneratePdsaRecordsJob).
 */
trait TracksScheduledJobRun
{
    /**
     * Period keys with a successful ScheduledJobRun, fetched once per job
     * invocation instead of once per candidate period.
     *
     * @return array<string, true>
     */
    private function completedPeriodKeys(string $jobName): array
    {
        return ScheduledJobRun::query()
            ->where('job_name', $jobName)
            ->where('status', 'success')
            ->pluck('period_key')
            ->flip()
            ->map(fn () => true)
            ->all();
    }

    /**
     * A run killed mid-flight (job timeout, worker crash) leaves its row stuck
     * at status='running' forever, since nothing else transitions it. Reset
     * anything older than the job timeout so the next tick retries it.
     */
    private function recoverStaleRuns(string $jobName): void
    {
        ScheduledJobRun::query()
            ->where('job_name', $jobName)
            ->where('status', 'running')
            ->where('started_at', '<', now()->subSeconds($this->timeout))
            ->update([
                'status' => 'failed',
                'finished_at' => now(),
                'error_message' => 'Run tidak selesai (timeout/interrupted) — akan dicoba ulang pada siklus berikutnya.',
            ]);
    }

    private function beginRun(string $jobName, string $periodKey, array $attributes): ScheduledJobRun
    {
        return ScheduledJobRun::updateOrCreate(
            ['job_name' => $jobName, 'period_key' => $periodKey],
            array_merge($attributes, [
                'status' => 'running',
                'started_at' => now(),
                'finished_at' => null,
                'records_created' => 0,
                'notifications_sent' => 0,
                'error_message' => null,
            ])
        );
    }

    /**
     * Bulk-notify one unit's penanggungjawab_unit managers per affected unit,
     * avoiding a per-unit manager lookup query.
     *
     * @param  Collection<int, int>  $unitIds
     * @return int number of units notified
     */
    private function notifyUnitManagers(Collection $unitIds, \Closure $notificationFactory): int
    {
        $uniqueUnitIds = $unitIds->unique()->values();

        if ($uniqueUnitIds->isEmpty()) {
            return 0;
        }

        $unitsById = Unit::whereIn('id', $uniqueUnitIds)->get()->keyBy('id');

        $managers = User::whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))
            ->whereHas('units', fn ($q) => $q->whereIn('units.id', $uniqueUnitIds))
            ->with('units')
            ->get();

        $managersByUnit = $managers->flatMap(fn ($user) => $user->units->map(fn ($unit) => [
            'unit_id' => $unit->id,
            'user' => $user,
        ]))->groupBy('unit_id');

        $uniqueUnitIds->each(function (int $unitId) use ($unitsById, $managersByUnit, $notificationFactory) {
            $unit = $unitsById->get($unitId);
            $unitManagers = $managersByUnit->get($unitId, collect())->pluck('user');

            $notificationFactory($unit)->sendToDatabase($unitManagers);
        });

        return $uniqueUnitIds->count();
    }
}
