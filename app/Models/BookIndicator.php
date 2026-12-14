<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Events\BookIndicatorSnapshotChanged;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['book_id', 'indicator_id', 'snapshot_data'])]
class BookIndicator extends Pivot
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $eventName): void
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

    protected static function booted(): void
    {
        static::updated(function (self $bookIndicator): void {
            if ($bookIndicator->wasChanged('snapshot_data')) {
                BookIndicatorSnapshotChanged::dispatch($bookIndicator);
            }
        });
    }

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

    /**
     * Target milik buku ini, dibaca dari snapshot_data (ADR-008).
     *
     * Kunci `target_pencapaian` yang ada tapi bernilai null adalah keputusan yang
     * disengaja: buku tahun lama yang targetnya tidak punya sumber dokumen. Nilai
     * itu tidak boleh diganti target master, karena master berisi target tahun
     * berjalan dan akan membuat capaian tahun lama dinilai dengan target yang salah.
     * Hanya snapshot lama yang sama sekali tidak memuat kunci itu yang jatuh ke master.
     *
     * @return array{target: float|null, target_type: string}
     */
    public static function resolveTarget(mixed $snapshot, ?Indicator $indicator): array
    {
        $snapshot = is_array($snapshot) ? $snapshot : [];

        if (array_key_exists('target_pencapaian', $snapshot)) {
            $raw = $snapshot['target_pencapaian'];
            $target = $raw === null || $raw === '' ? null : (float) $raw;
        } else {
            $target = $indicator?->target_pencapaian !== null ? (float) $indicator->target_pencapaian : null;
        }

        $targetType = $snapshot['target_type'] ?? $indicator?->target_type ?? 'maximize';

        return ['target' => $target, 'target_type' => $targetType];
    }

    /**
     * Satuan milik buku ini. Semua pembaca (input, laporan, dasbor) harus lewat sini
     * supaya angka yang diketik operator dihitung dengan satuan yang sama di laporan.
     */
    public static function resolveSatuan(mixed $snapshot, ?Indicator $indicator): SatuanPengukur
    {
        $snapshot = is_array($snapshot) ? $snapshot : [];

        return SatuanPengukur::fromNullable($snapshot['satuan_pengukur'] ?? $indicator?->satuan_pengukur);
    }

    public function satuan(): SatuanPengukur
    {
        return self::resolveSatuan($this->snapshot_data, $this->indicator);
    }

    /**
     * Indikator keuangan seperti Cost Recovery Rate: pembilang boleh lebih besar
     * dari penyebut. Selain itu N tidak boleh melebihi D.
     */
    public static function resolveBolehLebih(mixed $snapshot): bool
    {
        return is_array($snapshot) && (bool) ($snapshot['boleh_lebih_dari_100'] ?? false);
    }

    public function bolehMelebihi(): bool
    {
        return self::resolveBolehLebih($this->snapshot_data) && ! $this->satuan()->isAbsolute();
    }

    /** Label target lengkap dengan satuannya, atau null bila buku ini tidak bertarget. */
    public function targetLabel(): ?string
    {
        ['target' => $target, 'target_type' => $type] = self::resolveTarget($this->snapshot_data, $this->indicator);

        return $target === null
            ? null
            : $this->satuan()->targetLabel($target, TargetType::tryFrom((string) $type) ?? TargetType::Maximize, $this->bolehMelebihi());
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(IndicatorUnitMapping::class, 'book_indicator_id', 'id');
    }
}
