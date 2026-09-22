<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['name', 'code', 'pic_user_id', 'atasan_user_id', 'jabatan_atasan', 'is_active'])]
class Unit extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', $this->name);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function picUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id')->withTrashed();
    }

    /**
     * Atasan langsung unit (Kabid atau Kabag) yang menandatangani kotak
     * "Disetujui oleh" pada laporan mutu bulanan unit ini.
     */
    public function atasanUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atasan_user_id')->withTrashed();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(IndicatorUnitMapping::class);
    }

    /**
     * A unit is only usable once it has at least one indicator mapped in the
     * currently active book; otherwise Input Harian would have nothing to show.
     */
    public function hasActiveIndicators(): bool
    {
        return $this->mappings()
            ->whereHas('bookIndicator.book', fn ($query) => $query->where('status', BookStatus::Active))
            ->exists();
    }

    public function scopeActiveWithoutIndicators(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereDoesntHave('mappings.bookIndicator.book', fn ($query) => $query->where('status', BookStatus::Active));
    }

    /**
     * A unit without a PIC cannot receive the 12 WA event types that resolve
     * their recipient via resolvePicRecipient() — those messages fail silently
     * with error=no_pic (see ADR-022).
     */
    public function hasPic(): bool
    {
        return $this->pic_user_id !== null;
    }

    public function scopeActiveWithoutPic(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNull('pic_user_id');
    }
}
