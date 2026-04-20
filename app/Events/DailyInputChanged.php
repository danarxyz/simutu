<?php

namespace App\Events;

use App\Models\DailyInput;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DailyInputChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly DailyInput $dailyInput) {}
}
