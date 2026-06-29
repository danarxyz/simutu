<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\User;
use App\Services\WaNotificationService;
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
            ->chunk(100, function ($periods) use ($now) {
                foreach ($periods as $period) {
                    $period->update(['is_open' => false, 'locked_at' => $now]);

                    $period->loadMissing('unit');
                    $monthYear = \Carbon\Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

                    $unitUsers = User::whereHas('units', fn ($q) => $q->where('units.id', $period->unit_id))
                        ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pengisi_data_unit', 'penanggungjawab_unit']))
                        ->get();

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
            ->chunk(100, function ($periods) use ($now, $graceDays) {
            foreach ($periods as $period) {
                // The cutoff date is the start of the next month + grace days
                $cutoffDate = \Carbon\Carbon::create($period->period_year, $period->period_month, 1)
                                ->addMonth()
                                ->addDays($graceDays)
                                ->startOfDay();

                if ($now->greaterThanOrEqualTo($cutoffDate)) {
                    $period->update([
                        'is_open' => false,
                        'locked_at' => $now,
                    ]);

                    $period->loadMissing('unit.picUser');

                    $monthYear = \Carbon\Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

                    if ($period->unit) {
                        app(WaNotificationService::class)->dispatchForUnit(
                            WaEventType::SubmissionLocked,
                            $period->unit,
                            [
                                'unit_name'  => $period->unit->name,
                                'pic_name'   => $period->unit->picUser?->name ?? '-',
                                'month_year' => $monthYear,
                            ]
                        );
                    }

                    $unitUsers = User::whereHas('units', fn ($q) => $q->where('units.id', $period->unit_id))
                        ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pengisi_data_unit', 'penanggungjawab_unit']))
                        ->get();

                    Notification::make()
                        ->title('Periode Input Dikunci')
                        ->body("Periode {$monthYear} sudah dikunci. Input data tidak lagi bisa dilakukan.")
                        ->warning()
                        ->actions([
                            NotificationAction::make('lihat')
                                ->label('Lihat Laporan')
                                ->url(url('/unit/laporan-unit')),
                        ])
                        ->sendToDatabase($unitUsers);
                }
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
