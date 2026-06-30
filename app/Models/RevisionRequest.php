<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RevisionStatus;
use App\Observers\RevisionRequestObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['submission_period_id', 'user_id', 'reason', 'status', 'admin_note', 'open_until'])]
#[ObservedBy(RevisionRequestObserver::class)]
class RevisionRequest extends Model
{
    use HasFactory;
    use LogsActivity;

    protected function casts(): array
    {
        return ['status' => RevisionStatus::class];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $period = $this->relationLoaded('submissionPeriod')
            ? $this->submissionPeriod
            : $this->submissionPeriod()->first();

        if (! $period) {
            $activity->properties = $activity->properties->put('subject_label', "Permintaan Revisi #{$this->id}");

            return;
        }

        $monthYear = Carbon::create(2000, $period->period_month, 1)->locale('id')->translatedFormat('F').' '.$period->period_year;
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
