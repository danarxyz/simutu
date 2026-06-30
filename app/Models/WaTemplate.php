<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WaEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['event_type', 'name', 'body', 'available_vars', 'is_active'])]
class WaTemplate extends Model
{
    use HasFactory;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('config')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', $this->name);
    }

    protected function casts(): array
    {
        return [
            'event_type' => WaEventType::class,
            'available_vars' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(WaNotificationRule::class);
    }
}
