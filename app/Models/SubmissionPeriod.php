<?php

namespace App\Models;

use App\Models\Scopes\UnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([UnitScope::class])]
#[Fillable(['book_id', 'unit_id', 'period_month', 'period_year', 'is_open', 'opened_at', 'locked_at', 'opened_by', 'open_reason', 'open_until'])]
class SubmissionPeriod extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $activity->properties = $activity->properties->put(
            'subject_label',
            'Periode ' . ($bulan[$this->period_month] ?? $this->period_month) . ' ' . $this->period_year
        );
    }
    use HasFactory;
    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'opened_at'  => 'datetime',
            'locked_at'  => 'datetime',
            'open_until' => 'datetime',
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
}
