<?php

namespace App\Observers;

use App\Enums\WaEventType;
use App\Models\SubmissionPeriod;
use App\Services\WaNotificationService;
use Carbon\Carbon;

class SubmissionPeriodObserver
{
    public function updated(SubmissionPeriod $period): void
    {
        if (! $period->wasChanged('is_open') || ! $period->is_open) {
            return;
        }

        if ($period->getOriginal('validation_status') === 'approved') {
            $period->updateQuietly([
                'validation_status' => null,
                'submitted_at' => null,
                'submitted_by' => null,
                'validated_by' => null,
                'validated_at' => null,
            ]);
        }

        // Reset one-time nudge flag so reminder fires again after admin unlocks
        if ($period->auto_reminded_at !== null) {
            $period->updateQuietly(['auto_reminded_at' => null]);
        }

        $period->loadMissing('unit.picUser');

        if (! $period->unit) {
            return;
        }

        $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::SubmissionOpened,
            $period->unit,
            [
                'unit_name' => $period->unit->name,
                'pic_name' => $period->unit->picUser?->name ?? '-',
                'month_year' => $monthYear,
            ]
        );
    }
}
