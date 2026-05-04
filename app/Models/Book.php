<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['year', 'title', 'status'])]
class Book extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty();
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
