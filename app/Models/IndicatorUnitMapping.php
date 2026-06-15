<?php

namespace App\Models;

use App\Models\Scopes\UnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([UnitScope::class])]
#[Fillable(['book_indicator_id', 'unit_id'])]
class IndicatorUnitMapping extends Model
{
    use HasFactory;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function bookIndicator(): BelongsTo
    {
        return $this->belongsTo(BookIndicator::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function dailyInputs(): HasMany
    {
        return $this->hasMany(DailyInput::class, 'mapping_id');
    }

    public function submissionPeriods(): HasMany
    {
        return $this->hasMany(SubmissionPeriod::class, 'mapping_id');
    }

    public function pdsaRecords(): HasMany
    {
        return $this->hasMany(PdsaRecord::class, 'mapping_id');
    }

    public function atlRecords(): HasMany
    {
        return $this->hasMany(AtlRecord::class, 'mapping_id');
    }
}
