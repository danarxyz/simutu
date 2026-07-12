<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\User;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Tries(1)]
#[FailOnTimeout]
class LockSubmissionPeriodsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'submission-periods'];
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);

        $now = now();

        // Auto-lock manually-opened periods that have passed open_until
        SubmissionPeriod::where('is_open', true)
            ->whereNotNull('open_until')
            ->where('open_until', '<=', now())
            ->chunkById(100, function ($periods) use ($now) {
                $unitIds = $periods->pluck('unit_id')->unique()->filter();

                // Get all relevant users in one query
                $users = User::whereHas('units', fn ($q) => $q->whereIn('units.id', $unitIds))
                    ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pengisi_data_unit', 'penanggungjawab_unit']))
                    ->with('units')
                    ->get();

                // Group users by unit ID
                $usersByUnit = $users->flatMap(function ($user) {
                    return $user->units->map(fn ($unit) => [
                        'unit_id' => $unit->id,
                        'user' => $user,
                    ]);
                })->groupBy('unit_id');

                foreach ($periods as $period) {
                    $period->update(['is_open' => false, 'locked_at' => $now]);

                    $period->loadMissing('unit');
                    $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

                    $unitUsers = $usersByUnit->get($period->unit_id, collect())->pluck('user');

                    Notification::make()
                        ->title('Periode Input Dikunci Kembali')
                        ->body("Periode {$monthYear} unit {$period->unit?->name} telah dikunci kembali sesuai jadwal.")
                        ->warning()
                        ->sendToDatabase($unitUsers);
                }
            });

        // Find open periods and check if they have passed their grace period
        SubmissionPeriod::where('is_open', true)
            ->whereNull('open_until')
            ->chunkById(100, function ($periods) use ($now, $graceDays) {
                // First, determine which periods should be locked
                $periodsToLock = $periods->filter(function ($period) use ($now, $graceDays) {
                    $cutoffDate = Carbon::create($period->period_year, $period->period_month, 1)
                        ->addMonth()
                        ->addDays($graceDays)
                        ->startOfDay();

                    return $now->greaterThanOrEqualTo($cutoffDate);
                });

                if ($periodsToLock->isEmpty()) {
                    return;
                }

                $unitIds = $periodsToLock->pluck('unit_id')->unique()->filter();

                // Get all relevant users in one query
                $users = User::whereHas('units', fn ($q) => $q->whereIn('units.id', $unitIds))
                    ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pengisi_data_unit', 'penanggungjawab_unit']))
                    ->with('units')
                    ->get();

                // Group users by unit ID
                $usersByUnit = $users->flatMap(function ($user) {
                    return $user->units->map(fn ($unit) => [
                        'unit_id' => $unit->id,
                        'user' => $user,
                    ]);
                })->groupBy('unit_id');

                foreach ($periodsToLock as $period) {
                    $period->update([
                        'is_open' => false,
                        'locked_at' => $now,
                    ]);

                    $period->loadMissing('unit.picUser');

                    $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

                    if ($period->unit) {
                        app(WaNotificationService::class)->dispatchForUnit(
                            WaEventType::SubmissionLocked,
                            $period->unit,
                            [
                                'unit_name' => $period->unit->name,
                                'pic_name' => $period->unit->picUser?->name ?? '-',
                                'month_year' => $monthYear,
                            ]
                        );
                    }

                    $unitUsers = $usersByUnit->get($period->unit_id, collect())->pluck('user');

                    Notification::make()
                        ->title('Periode Input Dikunci')
                        ->body("Periode {$monthYear} sudah dikunci. Input data tidak lagi bisa dilakukan.")
                        ->warning()
                        ->actions([
                            NotificationAction::make('lihat')
                                ->label('Lihat Laporan')
                                ->url(url('/unit/laporan-unit'))
                                ->markAsRead(),
                        ])
                        ->sendToDatabase($unitUsers);
                }
            });
    }

    public function failed(?\Throwable $exception): void
    {
        $admins = User::role('admin')->get();

        Notification::make()
            ->title('Lock Periode Gagal')
            ->body('Proses penguncian periode otomatis gagal. Periksa dan kunci manual jika perlu.')
            ->danger()
            ->sendToDatabase($admins);
    }
}
