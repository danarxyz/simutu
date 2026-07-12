<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\BookStatus;
use App\Enums\RecordStatus;
use App\Enums\SettingKey;
use App\Jobs\Concerns\TracksScheduledJobRun;
use App\Models\Book;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\Carbon;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Tries(1)]
#[FailOnTimeout]
class GeneratePdsaRecordsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksScheduledJobRun;

    public int $timeout = 300;

    private const JOB_NAME = 'generate_pdsa_records';

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'pdsa'];
    }

    /**
     * Execute the job.
     *
     * Runs daily at 00:15, but only evaluates once we're in the quarter following
     * January, April, July, or October's just-completed quarter. Evaluates the
     * just-completed quarter and auto-generates PdsaRecord entries for every
     * active IndicatorUnitMapping whose quarterly aggregate is 'Tidak Tercapai'.
     * No upper bound on the catch-up window: if a run is missed (server downtime),
     * the next successful run within the same evaluation quarter will self-heal,
     * since record creation is idempotent and notifications only fire for
     * newly-created records. A run that dies mid-flight (timeout, worker crash)
     * is recovered by recoverStaleRuns() so the next tick retries it instead of
     * leaving it stuck at status='running' forever.
     */
    public function handle(LaporanService $laporanService): void
    {
        $this->recoverStaleRuns(self::JOB_NAME);

        $now = now();
        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);

        foreach ($this->eligiblePeriods($now, $graceDays) as [$evalYear, $quarter]) {
            $this->processPeriod($laporanService, $evalYear, $quarter);
        }
    }

    /** @return array<int, array{0: int, 1: int}> */
    private function eligiblePeriods(Carbon $now, int $graceDays): array
    {
        $completed = $this->completedPeriodKeys(self::JOB_NAME);

        return Book::query()
            ->where('status', BookStatus::Active)
            ->pluck('year')
            ->unique()
            ->flatMap(function (int $year) use ($now, $graceDays, $completed): array {
                $periods = [];

                for ($quarter = 1; $quarter <= 4; $quarter++) {
                    $cutoffDate = Carbon::create($year, $this->quarterEndMonth($quarter), 1)
                        ->addMonth()
                        ->addDays($graceDays)
                        ->startOfDay();

                    if ($now->gte($cutoffDate) && ! isset($completed[$this->periodKey($year, $quarter)])) {
                        $periods[] = [$year, $quarter];
                    }
                }

                return $periods;
            })
            ->values()
            ->all();
    }

    private function processPeriod(LaporanService $laporanService, int $evalYear, int $quarter): void
    {
        $run = $this->beginRun(self::JOB_NAME, $this->periodKey($evalYear, $quarter), [
            'period_type' => 'quarterly',
            'period_month' => null,
            'period_quarter' => $quarter,
            'period_year' => $evalYear,
        ]);

        $affectedUnitIds = collect();
        $recordsCreated = 0;

        try {
            IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->whereHas('bookIndicator.book', fn ($q) => $q
                    ->where('status', BookStatus::Active)
                    ->where('year', $evalYear))
                ->chunk(100, function ($mappings) use ($laporanService, $quarter, $evalYear, &$affectedUnitIds, &$recordsCreated) {
                    $agregatByMapping = $laporanService->getAgregatTriwulanBulk($mappings->pluck('id')->all(), $evalYear, $quarter);

                    foreach ($mappings as $mapping) {
                        $agregat = $agregatByMapping->get($mapping->id, ['status' => null, 'bulan_dengan_data' => 0]);

                        if ($agregat['status'] !== 'Tidak Tercapai' || ($agregat['bulan_dengan_data'] ?? 0) <= 0) {
                            continue;
                        }

                        try {
                            $record = PdsaRecord::withoutGlobalScope(MappingUnitScope::class)
                                ->firstOrCreate(
                                    [
                                        'mapping_id' => $mapping->id,
                                        'trigger_quarter' => $quarter,
                                        'trigger_year_start' => $evalYear,
                                    ],
                                    ['status' => RecordStatus::Pending]
                                );

                            if ($record->wasRecentlyCreated) {
                                $affectedUnitIds->push($mapping->unit_id);
                                $recordsCreated++;
                            }
                        } catch (UniqueConstraintViolationException) {
                            // Idempotent — a concurrent run already created it, skip silently.
                        }
                    }
                });

            $notified = $this->notifyUnitManagers(
                $affectedUnitIds,
                fn ($unit) => Notification::make()
                    ->title('PDSA Baru Perlu Diisi')
                    ->body("Unit {$unit?->name}, Triwulan {$quarter} {$evalYear}: PDSA baru tersedia.")
                    ->actions([
                        NotificationAction::make('lihat')
                            ->label('Buka PDSA')
                            ->url(url('/unit/resources/pdsa-records'))
                            ->markAsRead(),
                    ]),
            );

            $run->update([
                'status' => 'success',
                'finished_at' => now(),
                'records_created' => $recordsCreated,
                'notifications_sent' => $notified,
            ]);
        } catch (\Throwable $exception) {
            $run->update([
                'status' => 'failed',
                'finished_at' => now(),
                'records_created' => $recordsCreated,
                'notifications_sent' => $affectedUnitIds->unique()->count(),
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function quarterEndMonth(int $quarter): int
    {
        return match ($quarter) {
            1 => 3,
            2 => 6,
            3 => 9,
            4 => 12,
        };
    }

    private function periodKey(int $year, int $quarter): string
    {
        return sprintf('%04d-Q%d', $year, $quarter);
    }

    public function failed(?\Throwable $exception): void
    {
        $admins = User::role('admin')->get();

        Notification::make()
            ->title('Generate PDSA Gagal')
            ->body('Proses generate PDSA triwulanan gagal. Cek Horizon untuk detail.')
            ->danger()
            ->sendToDatabase($admins);
    }
}
