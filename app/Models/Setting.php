<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['key', 'value', 'description', 'updated_by'])]
class Setting extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('config')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $attributes = $activity->properties->get('attributes', []);
        $attributes['kunci_pengaturan'] = $this->key;
        $activity->properties = $activity->properties
            ->put('attributes', $attributes)
            ->put('subject_label', $this->description);
    }
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
