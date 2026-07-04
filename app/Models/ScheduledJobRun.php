<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'job_name',
    'period_type',
    'period_month',
    'period_quarter',
    'period_year',
    'period_key',
    'status',
    'started_at',
    'finished_at',
    'records_created',
    'notifications_sent',
    'error_message',
])]
class ScheduledJobRun extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
