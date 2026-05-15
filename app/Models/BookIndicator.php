<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['book_id', 'indicator_id', 'snapshot_data'])]
class BookIndicator extends Pivot
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }
    protected $table = 'book_indicators';

    public $incrementing = true;

    protected function casts(): array
    {
        return ['snapshot_data' => 'array'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(IndicatorUnitMapping::class, 'book_indicator_id', 'id');
    }
}
