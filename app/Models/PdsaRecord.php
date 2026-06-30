<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Scopes\MappingUnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([MappingUnitScope::class])]
#[Fillable(['mapping_id', 'trigger_quarter', 'trigger_year_start', 'plan', 'do_description', 'study', 'action_taken', 'status', 'admin_note', 'submitted_by', 'submitted_at'])]
class PdsaRecord extends Model
{
    use LogsActivity;

    private const ALLOWED_TAGS = '<p><br><strong><b><em><i><u><ul><ol><li><blockquote><h2><h3><a><span>';

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $record): void {
            foreach (['plan', 'do_description', 'study', 'action_taken', 'admin_note'] as $field) {
                if (isset($record->{$field})) {
                    $record->{$field} = strip_tags($record->{$field}, self::ALLOWED_TAGS);
                }
            }
        });
    }

    public static function availableYears(): array
    {
        return Cache::remember('pdsa_records.available_years', now()->addHour(), fn () =>
            static::withoutGlobalScopes()->distinct()
                ->orderByDesc('trigger_year_start')
                ->pluck('trigger_year_start', 'trigger_year_start')
                ->all()
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put(
            'subject_label',
            "PDSA TW {$this->trigger_quarter} / {$this->trigger_year_start}"
        );
    }
    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'status'       => RecordStatus::class,
        ];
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
