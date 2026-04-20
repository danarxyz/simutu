<?php

namespace App\Observers;

use App\Events\DailyInputChanged;
use App\Models\DailyInput;

class DailyInputObserver
{
    public function saved(DailyInput $dailyInput): void
    {
        DailyInputChanged::dispatch($dailyInput);
    }

    public function deleted(DailyInput $dailyInput): void
    {
        DailyInputChanged::dispatch($dailyInput);
    }
}
