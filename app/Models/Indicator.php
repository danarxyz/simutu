<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Models\Scopes\UnitScope;
use App\Services\SatuanBukuService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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
    'is_active', 'draft_data', 'draft_owner_id', 'boleh_lebih_dari_100',
])]
class Indicator extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    /**
     * Baris buku yang definisi ukurnya ikut diperbarui pada penyimpanan terakhir.
     * Dibaca halaman edit untuk memberi tahu admin.
     *
     * @var Collection<int, BookIndicator>|null
     */
    public ?Collection $bukuDiselaraskan = null;

    /** Target kamus lengkap dengan satuannya, atau null bila belum diisi. */
    public function targetLabel(): ?string
    {
        return $this->target_pencapaian === null
            ? null
            : SatuanPengukur::fromNullable($this->satuan_pengukur)->targetLabel(
                (float) $this->target_pencapaian,
                TargetType::tryFrom((string) $this->target_type) ?? TargetType::Maximize,
                (bool) $this->boleh_lebih_dari_100,
            );
    }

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

        // Figura Mutu caches indicator wording and targets per unit for an hour.
        // Without this, correcting a typo or a target leaves the stale text on
        // screen and in the downloaded PDF, which reads as the edit being lost.
        static::saved(function (self $indicator): void {
            $indicator->bukuDiselaraskan = app(SatuanBukuService::class)->selaraskan($indicator);
            $indicator->flushFiguraCache();
        });
        static::deleted(fn (self $indicator) => $indicator->flushFiguraCache());
    }

    private function flushFiguraCache(): void
    {
        IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator', fn ($query) => $query->where('indicator_id', $this->id))
            ->distinct()
            ->pluck('unit_id')
            ->each(fn ($unitId) => Cache::tags(["figura-rows-{$unitId}"])->flush());
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'boleh_lebih_dari_100' => 'boolean',
            'draft_data' => 'array',
            'target_pencapaian' => 'decimal:2',
            'periode_analisa_dan_pelaporan' => 'array',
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
