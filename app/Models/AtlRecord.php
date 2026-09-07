<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Scopes\MappingUnitScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([MappingUnitScope::class])]
#[Fillable(['mapping_id', 'period_month', 'period_year', 'root_cause', 'action_plan', 'status', 'admin_note', 'submitted_by', 'submitted_at'])]
class AtlRecord extends Model
{
    use LogsActivity;

    private const ALLOWED_TAGS = '<p><br><strong><b><em><i><u><ul><ol><li><blockquote><h2><h3><a><span>';

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $record): void {
            foreach (['root_cause', 'action_plan', 'admin_note'] as $field) {
                if (isset($record->{$field})) {
                    $record->{$field} = strip_tags($record->{$field}, self::ALLOWED_TAGS);
                }
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put(
            'subject_label',
            'Tindak Lanjut '.Carbon::create(2000, $this->period_month, 1)->locale('id')->translatedFormat('F').' '.$this->period_year
        );
    }

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'status' => RecordStatus::class,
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
