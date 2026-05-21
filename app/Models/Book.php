<?php

namespace App\Models;

use App\Enums\BookStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['year', 'title', 'status'])]
class Book extends Model
{
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return ['status' => BookStatus::class];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', "{$this->title} ({$this->year})");
    }

    public static function availableYears(): array
    {
        return Cache::remember('books.available_years', now()->addHour(), fn () =>
            static::orderByDesc('year')->pluck('year', 'year')->all()
        );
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
