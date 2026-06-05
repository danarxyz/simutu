<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable([
    'judul_indikator', 'dasar_pemikiran', 'dimensi_mutu', 'tujuan_peningkatan_mutu', 'definisi_operasional',
    'jenis_indikator', 'satuan_pengukur', 'layer',
    'numerator', 'denominator', 'formula', 'target_pencapaian', 'target_type',
    'kriteria_inklusi', 'kriteria_eksklusi',
    'metode_pengumpulan_data', 'sumber_data', 'instrumen_pengambilan_data', 'besar_sample',
    'cara_pengambilan_sample', 'periode_pengumpulan_data', 'penyajian_data',
    'periode_analisa_dan_pelaporan', 'penanggung_jawab',
    'is_active', 'draft_data',
])]
class Indicator extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', $this->judul_indikator);
    }

    protected static function booted(): void
    {
        static::saving(function (self $indicator) {
            $indicator->formula = match ($indicator->satuan_pengukur) {
                'persentase' => 'Numerator / Denominator × 100%',
                'permil' => 'Numerator / Denominator × 1.000‰',
                'rasio' => 'Numerator / Denominator',
                'jumlah_hari' => 'Jumlah Hari (Numerator)',
                'jumlah_kejadian' => 'Jumlah Kejadian (Numerator)',
                default => 'Numerator / Denominator × 100%',
            };
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'draft_data' => 'array',
            'target_pencapaian' => 'decimal:2',
        ];
    }

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_indicators')
            ->using(BookIndicator::class)
            ->withPivot('snapshot_data')
            ->withTimestamps();
    }

    public function bookIndicators(): HasMany
    {
        return $this->hasMany(BookIndicator::class);
    }
}
