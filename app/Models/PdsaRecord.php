<?php

namespace App\Models;

use App\Models\Scopes\MappingUnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([MappingUnitScope::class])]
#[Fillable(['mapping_id', 'trigger_quarter', 'trigger_year_start', 'plan', 'do_description', 'study', 'action_taken', 'status', 'admin_note', 'submitted_by', 'submitted_at'])]
class PdsaRecord extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty();
    }
    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    public function getPeriodLabelAttribute(): string
    {
        return "TW {$this->trigger_quarter} / {$this->trigger_year_start}";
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
