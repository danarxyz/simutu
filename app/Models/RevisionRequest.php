<?php

namespace App\Models;

use App\Observers\RevisionRequestObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['submission_period_id', 'user_id', 'reason', 'status', 'admin_note', 'open_until'])]
#[ObservedBy(RevisionRequestObserver::class)]
class RevisionRequest extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $bulan  = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                   'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $period = $this->relationLoaded('submissionPeriod')
            ? $this->submissionPeriod
            : $this->submissionPeriod()->first();

        if (! $period) {
            $activity->properties = $activity->properties->put('subject_label', "Permintaan Revisi #{$this->id}");
            return;
        }

        $monthYear = ($bulan[$period->period_month] ?? $period->period_month) . ' ' . $period->period_year;
        $activity->properties = $activity->properties->put('subject_label', "Permintaan Buka Periode {$monthYear}");
    }

    public function submissionPeriod(): BelongsTo
    {
        return $this->belongsTo(SubmissionPeriod::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
