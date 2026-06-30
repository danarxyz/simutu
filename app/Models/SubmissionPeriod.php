<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\UnitScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([UnitScope::class])]
#[Fillable([
    'book_id', 'unit_id', 'period_month', 'period_year',
    'is_open', 'opened_at', 'locked_at', 'opened_by', 'open_reason', 'open_until', 'auto_reminded_at',
    'validation_status', 'submitted_at', 'submitted_by', 'validated_by', 'validated_at', 'rejection_note',
])]
class SubmissionPeriod extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('data')
            ->logOnly(['is_open', 'opened_at', 'locked_at', 'opened_by', 'open_reason', 'open_until'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->merge(array_filter([
            'subject_label' => 'Periode '.Carbon::create(2000, $this->period_month, 1)->locale('id')->translatedFormat('F').' '.$this->period_year,
            'change_reason' => $this->open_reason,
        ]));
    }

    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'opened_at' => 'datetime',
            'locked_at' => 'datetime',
            'open_until' => 'datetime',
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
            'auto_reminded_at' => 'datetime',
        ];
    }

    public function scopeEffectivelyOpen(Builder $query): Builder
    {
        return $query->where('is_open', true)
            ->where(fn ($q) => $q->whereNull('open_until')->orWhere('open_until', '>', now()));
    }

    public function scopeEffectivelyClosed(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->where('is_open', false)
            ->orWhere(fn ($q2) => $q2->where('is_open', true)
                ->whereNotNull('open_until')
                ->where('open_until', '<=', now()))
        );
    }

    public function getIsEffectivelyOpenAttribute(): bool
    {
        return $this->is_open && ($this->open_until === null || $this->open_until->isFuture());
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by')->withTrashed();
    }

    public function indicatorValidations(): HasMany
    {
        return $this->hasMany(IndicatorValidation::class);
    }
}
