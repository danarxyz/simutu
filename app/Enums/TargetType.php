<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TargetType: string implements HasLabel
{
    case Maximize = 'maximize';
    case Minimize = 'minimize';

    public function getLabel(): string
    {
        return match ($this) {
            self::Maximize => 'Maximize (≥ Target)',
            self::Minimize => 'Minimize (≤ Target)',
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Maximize => '≥',
            self::Minimize => '≤',
        };
    }

    /**
     * Simbol untuk label target. Target maksimal yang sudah di plafon satuan
     * (100% untuk persentase) ditulis "=": tidak ada capaian di atas 100%,
     * jadi target itu berarti tepat sama dengan 100%, bukan "≥ 100%".
     * Plafon dibaca per indikator dari target di database, tidak dikunci.
     */
    public function symbolFor(float $target, ?float $ceiling = 100.0): string
    {
        if ($this === self::Maximize && $ceiling !== null && $target >= $ceiling) {
            return '=';
        }

        return $this->symbol();
    }

    public function isAchieved(float $value, float $target): bool
    {
        return match ($this) {
            self::Maximize => $value >= $target,
            self::Minimize => $value <= $target,
        };
    }
}
