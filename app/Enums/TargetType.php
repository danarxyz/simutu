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

    public function isAchieved(float $value, float $target): bool
    {
        return match ($this) {
            self::Maximize => $value >= $target,
            self::Minimize => $value <= $target,
        };
    }
}
