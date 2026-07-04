<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\RevisionStatus;
use App\Models\RevisionRequest;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireRevisionRequestsJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        RevisionRequest::where('status', RevisionStatus::Pending)
            ->where('created_at', '<', now()->subDays(14))
            ->with('submissionPeriod.unit', 'user')
            ->chunkById(100, function ($expired) {
                foreach ($expired as $request) {
                    $request->update(['status' => RevisionStatus::Expired]);

                    $period = $request->submissionPeriod;
                    if ($period && $period->unit && $request->user) {
                        $monthYear = Carbon::create($period->period_year, $period->period_month, 1)
                            ->translatedFormat('F Y');

                        Notification::make()
                            ->title('Pengajuan Buka Periode Kadaluarsa')
                            ->body("Pengajuan untuk periode {$monthYear} unit {$period->unit->name} tidak mendapat respons selama 14 hari dan otomatis ditutup.")
                            ->warning()
                            ->sendToDatabase($request->user);
                    }
                }
            });
    }
}
