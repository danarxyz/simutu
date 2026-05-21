<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Scopes\MappingUnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([MappingUnitScope::class])]
#[Fillable(['mapping_id', 'period_month', 'period_year', 'root_cause', 'action_plan', 'status', 'admin_note', 'submitted_by', 'submitted_at'])]
class AtlRecord extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put(
            'subject_label',
            'Tindak Lanjut ' . \Carbon\Carbon::create(2000, $this->period_month, 1)->locale('id')->translatedFormat('F') . ' ' . $this->period_year
        );
    }
    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'status'       => RecordStatus::class,
        ];
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(IndicatorUnitMapping::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }
}
