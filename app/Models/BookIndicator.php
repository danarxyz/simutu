<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['book_id', 'indicator_id', 'snapshot_data'])]
class BookIndicator extends Pivot
{
    use HasFactory;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $eventName): void
    {
        $indicatorTitle = $this->indicator?->judul_indikator ?? 'Indikator';
        $bookYear = $this->book?->year ?? '';
        $activity->properties = $activity->properties->put('subject_label', "{$indicatorTitle} (Buku {$bookYear})");

        if ($eventName === 'created') {
            $activity->description = 'indicator_added';
            $activity->properties = $activity->properties->merge([
                'attributes' => [
                    'nama_indikator' => $indicatorTitle,
                    'buku_tahun' => $bookYear,
                ],
                'old' => [
                    'nama_indikator' => '-',
                    'buku_tahun' => '-',
                ],
            ]);
        } elseif ($eventName === 'deleted') {
            $activity->description = 'indicator_removed';
            $activity->properties = $activity->properties->merge([
                'attributes' => [
                    'nama_indikator' => '-',
                    'buku_tahun' => '-',
                ],
                'old' => [
                    'nama_indikator' => $indicatorTitle,
                    'buku_tahun' => $bookYear,
                ],
            ]);
        }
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
