<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TargetType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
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
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', $this->judul_indikator);
    }

    protected static function booted(): void
    {
        static::saving(function (self $indicator) {
            // Sanitize RichEditor HTML fields — only allow safe formatting tags
            $allowedTags = ['p', 'br', 'strong', 'em', 'ul', 'ol', 'li'];
            $richFields = ['dasar_pemikiran', 'tujuan_peningkatan_mutu', 'definisi_operasional', 'kriteria_inklusi', 'kriteria_eksklusi'];

            foreach ($richFields as $field) {
                if ($indicator->$field !== null) {
                    $indicator->$field = mb_substr(strip_tags($indicator->$field, $allowedTags), 0, 10000);
                }
            }

            $n = $indicator->numerator ?? 'Numerator';
            $d = $indicator->denominator ?? 'Denominator';

            $indicator->formula = match ($indicator->satuan_pengukur) {
                'persentase' => "{$n} / {$d} × 100%",
                'permil' => "{$n} / {$d} × 1.000‰",
                'rasio' => "{$n} / {$d}",
                'indeks' => "{$n} / {$d}",
                'jumlah_hari' => $n,
                'jumlah_kejadian' => $n,
                default => "{$n} / {$d} × 100%",
            };
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'draft_data' => 'array',
            'target_pencapaian' => 'decimal:2',
            'periode_analisa_dan_pelaporan' => 'array',
        ];
    }

    /**
     * The target direction as an enum. Deliberately an accessor method rather than a
     * cast on `target_type`: several screens and seeders still compare the raw column
     * against 'minimize' as a string, and casting would silently break them.
     */
    public function targetType(): TargetType
    {
        return TargetType::tryFrom((string) $this->target_type) ?? TargetType::Maximize;
    }

    /**
     * Plain-language target for staff, e.g. "maksimal 2%".
     */
    public function targetDisplay(): ?string
    {
        if ($this->target_pencapaian === null) {
            return null;
        }

        return $this->targetType()->targetPhrase((float) $this->target_pencapaian);
    }

    /**
     * Dense target for chips and table cells, e.g. "≤ 2%".
     */
    public function targetLabel(): ?string
    {
        if ($this->target_pencapaian === null) {
            return null;
        }

        return $this->targetType()->targetLabel((float) $this->target_pencapaian);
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
