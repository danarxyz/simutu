<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['year', 'title', 'status', 'peraturan_nomor', 'peraturan_tanggal', 'peraturan_tentang'])]
class Book extends Model
{
    use HasFactory;
    use LogsActivity;

    public ?string $pendingActivityReason = null;

    protected function casts(): array
    {
        return [
            'status' => BookStatus::class,
            'peraturan_tanggal' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', "{$this->title} ({$this->year})");

        if ($eventName === 'updated') {
            $attributes = $activity->properties->get('attributes', []);
            if (isset($attributes['status'])) {
                $statusVal = $attributes['status'] instanceof \BackedEnum ? $attributes['status']->value : $attributes['status'];
                if ($statusVal === 'active') {
                    $activity->description = 'activated';
                } elseif ($statusVal === 'archived') {
                    $activity->description = 'archived';
                }
            }
        }

        if ($this->pendingActivityReason) {
            $activity->properties = $activity->properties->put('change_reason', $this->pendingActivityReason);
        }
    }

    public const AVAILABLE_YEARS_CACHE_KEY = 'books.available_years';

    /**
     * Every year filter in the app reads this list, so a book missing from it
     * makes that whole year unreachable: the Tahun dropdown omits it and
     * ValidatesReportFilters rejects it as "tahun tidak tersedia". Invalidated
     * on save and delete, because an hour of staleness on a freshly created
     * book reads as the app ignoring data that was just entered.
     */
    public static function availableYears(): array
    {
        return Cache::remember(self::AVAILABLE_YEARS_CACHE_KEY, now()->addHour(), fn () => static::orderByDesc('year')->pluck('year', 'year')->all()
        );
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::AVAILABLE_YEARS_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::AVAILABLE_YEARS_CACHE_KEY));
    }

    public function indicators(): BelongsToMany
    {
        return $this->belongsToMany(Indicator::class, 'book_indicators')
            ->using(BookIndicator::class)
            ->withPivot('snapshot_data')
            ->withTimestamps();
    }

    public function bookIndicators(): HasMany
    {
        return $this->hasMany(BookIndicator::class);
    }

    public function submissionPeriods(): HasMany
    {
        return $this->hasMany(SubmissionPeriod::class);
    }
}
