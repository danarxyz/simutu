<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\BookStatus;
use App\Enums\RecordStatus;
use App\Enums\SettingKey;
use App\Jobs\Concerns\TracksScheduledJobRun;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\IndicatorUnitMapping;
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
class GenerateAtlRecordsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksScheduledJobRun;

    public int $timeout = 300;

    private const JOB_NAME = 'generate_atl_records';

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'atl'];
    }

    /**
     * Execute the job.
     *
     * Runs daily at 00:10. Evaluates the just-completed month and auto-generates
     * AtlRecord entries for every active IndicatorUnitMapping whose monthly
     * aggregate is 'Tidak Tercapai'. No upper bound on the catch-up window: if a
     * run is missed (server downtime), the next successful run for any day still
     * within the same evaluated month will self-heal, since record creation is
     * idempotent and notifications only fire for newly-created records. A run
     * that dies mid-flight (timeout, worker crash) is recovered by
     * recoverStaleRuns() so the next tick retries it instead of leaving it
     * stuck at status='running' forever.
     */
    public function handle(LaporanService $laporanService): void
    {
        $this->recoverStaleRuns(self::JOB_NAME);

        $now = now();
        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);

        foreach ($this->eligiblePeriods($now, $graceDays) as [$evalYear, $evalMonth]) {
            $this->processPeriod($laporanService, $evalYear, $evalMonth);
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

                for ($month = 1; $month <= 12; $month++) {
                    $cutoffDate = Carbon::create($year, $month, 1)
                        ->addMonth()
                        ->addDays($graceDays)
                        ->startOfDay();

                    if ($now->gte($cutoffDate) && ! isset($completed[$this->periodKey($year, $month)])) {
                        $periods[] = [$year, $month];
                    }
                }

                return $periods;
            })
            ->values()
            ->all();
    }

    private function processPeriod(LaporanService $laporanService, int $evalYear, int $evalMonth): void
    {
        $run = $this->beginRun(self::JOB_NAME, $this->periodKey($evalYear, $evalMonth), [
            'period_type' => 'monthly',
            'period_month' => $evalMonth,
            'period_quarter' => null,
            'period_year' => $evalYear,
        ]);

        $affectedUnitIds = collect();
        $recordsCreated = 0;

        try {
            IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->whereHas('bookIndicator.book', fn ($q) => $q
                    ->where('status', BookStatus::Active)
                    ->where('year', $evalYear))
                ->chunk(100, function ($mappings) use ($laporanService, $evalMonth, $evalYear, &$affectedUnitIds, &$recordsCreated) {
                    $capaianByMapping = $laporanService->getCapaianBulananBulk(
                        $mappings->pluck('id')->all(),
                        $evalYear,
                        $evalMonth,
                    );

                    foreach ($mappings as $mapping) {
                        $capaian = $capaianByMapping->get($mapping->id, []);

                        if (($capaian['status'] ?? null) !== 'Tidak Tercapai') {
                            continue;
                        }

                        try {
                            $record = AtlRecord::withoutGlobalScope(MappingUnitScope::class)
                                ->firstOrCreate(
                                    [
                                        'mapping_id' => $mapping->id,
                                        'period_month' => $evalMonth,
                                        'period_year' => $evalYear,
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

            $periode = Carbon::create($evalYear, $evalMonth, 1)->translatedFormat('F Y');

            $notified = $this->notifyUnitManagers(
                $affectedUnitIds,
                fn ($unit) => Notification::make()
                    ->title('ATL Baru Perlu Diisi')
                    ->body("Unit {$unit?->name}, {$periode}: ada indikator tidak tercapai yang perlu tindak lanjut.")
                    ->actions([
                        NotificationAction::make('lihat')
                            ->label('Buka ATL')
                            ->url(url('/unit/resources/atl-records'))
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

    private function periodKey(int $year, int $month): string
    {
        return sprintf('%04d-%02d', $year, $month);
    }

    public function failed(?\Throwable $exception): void
    {
        $admins = User::role('admin')->get();

        Notification::make()
            ->title('Generate ATL Gagal')
            ->body('Proses generate ATL bulanan gagal. Cek Horizon untuk detail.')
            ->danger()
            ->sendToDatabase($admins);
    }
}
