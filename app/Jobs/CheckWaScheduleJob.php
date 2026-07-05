<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\WaNotificationRule;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Tries(1)]
#[FailOnTimeout]
class CheckWaScheduleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('wa');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'wa', 'grace-period-reminder'];
    }

    public function handle(WaNotificationService $service): void
    {
        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);

        $rules = WaNotificationRule::query()
            ->where('is_active', true)
            ->whereNotNull('timing')
            ->whereHas('template', fn ($q) => $q
                ->where('event_type', WaEventType::GracePeriodReminder->value)
                ->where('is_active', true)
            )
            ->get();

        if ($rules->isEmpty()) {
            return;
        }

        $today = Carbon::today();

        SubmissionPeriod::query()
            ->effectivelyOpen()
            ->with('unit.picUser')
            ->chunk(100, function ($periods) use ($rules, $graceDays, $today, $service) {
                foreach ($periods as $period) {
                    $deadline = Carbon::create($period->period_year, $period->period_month, 1)
                        ->addMonth()
                        ->addDays($graceDays - 1)
                        ->startOfDay();

                    foreach ($rules as $rule) {
                        $offsetDays = (int) ($rule->timing['offset_days'] ?? 0);
                        $targetDate = $deadline->copy()->addDays($offsetDays);

                        if ($today->isSameDay($targetDate)) {
                            $unit = $period->unit;
                            $pic  = $unit->picUser;

                            $context = [
                                'unit_name'        => $unit->name,
                                'pic_name'         => $pic?->name ?? '',
                                'deadline'         => $deadline->format('d/m/Y'),
                                'month_year'       => Carbon::create($period->period_year, $period->period_month, 1)
                                    ->translatedFormat('F Y'),
                                'incomplete_count' => '',
                            ];

                            $service->dispatchForUnit(WaEventType::GracePeriodReminder, $unit, $context, ruleId: $rule->id);
                        }
                    }
                }
            });
    }
}
