<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SatuanPengukur;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[ScopedBy([MappingUnitScope::class])]
#[Fillable(['mapping_id', 'entered_by', 'input_date', 'numerator_value', 'denominator_value', 'notes'])]
class DailyInput extends Model
{
    use HasFactory;
    use LogsActivity;

    /**
     * Batas isian N dan D. PHP menyimpan 14 angka penting, jadi di atas ini sen
     * terbulatkan: N yang lebih besar dari D bisa terbaca sama lalu ditolak database.
     */
    public const NILAI_MAKS = 999_999_999_999.99;

    public const PESAN_NILAI_MAKS = 'Angka terlalu besar. Paling besar 999.999.999.999,99.';

    protected static function booted(): void
    {
        static::saving(function (DailyInput $dailyInput): void {
            $numerator = (float) $dailyInput->numerator_value;

            // Diisi di sini saja: kolom ini yang membuka CHECK N <= D di database.
            $dailyInput->boleh_lebih = false;

            if (max($numerator, (float) $dailyInput->denominator_value) > self::NILAI_MAKS) {
                throw ValidationException::withMessages(['numerator_value' => self::PESAN_NILAI_MAKS]);
            }

            if ($numerator < 0) {
                throw ValidationException::withMessages([
                    'numerator_value' => 'Numerator dan denominator tidak boleh bernilai negatif.',
                ]);
            }

            // Indikator berbasis hitungan (jumlah kejadian, jumlah hari) tidak
            // punya penyebut, jadi batas N <= D tidak berlaku bagi mereka.
            if ($dailyInput->denominator_value === null) {
                return;
            }

            $denominator = (float) $dailyInput->denominator_value;

            if ($denominator < 0) {
                throw ValidationException::withMessages([
                    'numerator_value' => 'Numerator dan denominator tidak boleh bernilai negatif.',
                ]);
            }

            $bolehLebih = ($denominator === 0.0 || $numerator > $denominator)
                && IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                    ->with('bookIndicator.indicator')
                    ->find($dailyInput->mapping_id)
                    ?->bookIndicator?->bolehMelebihi();

            if ($bolehLebih && $denominator === 0.0) {
                throw ValidationException::withMessages([
                    'numerator_value' => 'Penyebut harus lebih dari 0 untuk indikator ini.',
                ]);
            }

            if ($denominator === 0.0 && $numerator > 0.0) {
                throw ValidationException::withMessages([
                    'numerator_value' => 'Numerator harus 0 jika Denumerator 0.',
                ]);
            }

            if ($bolehLebih) {
                $dailyInput->boleh_lebih = true;

                return;
            }

            if ($denominator > 0.0 && $numerator > $denominator) {
                throw ValidationException::withMessages([
                    'numerator_value' => 'Numerator tidak boleh melebihi Denumerator.',
                ]);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('data')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->merge(array_filter([
            'subject_label' => 'Input Harian '.$this->input_date->format('d M Y'),
            'context_notes' => $this->notes,
        ]));
    }

    protected function casts(): array
    {
        return [
            'input_date' => 'date',
            'numerator_value' => 'decimal:2',
            'denominator_value' => 'decimal:2',
        ];
    }

    /**
     * Satuan hasil akhir indikator ini, diambil dari snapshot buku
     * supaya laporan lama tidak berubah saat indikator master diedit.
     */
    public function satuan(): SatuanPengukur
    {
        return $this->mapping?->bookIndicator?->satuan() ?? SatuanPengukur::Persentase;
    }

    protected function result(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->satuan()->hitung(
                (float) $this->numerator_value,
                (float) $this->denominator_value,
            )
        );
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(IndicatorUnitMapping::class);
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }
}
