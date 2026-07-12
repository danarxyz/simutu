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
            self::Maximize => 'Maksimalkan (target minimal)',
            self::Minimize => 'Minimalkan (target maksimal)',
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

    /**
     * Reads the target type out of a book_indicator snapshot array, which is what
     * every report screen uses as its source of truth instead of the live indicator row.
     */
    public static function fromSnapshot(array $snapshot): self
    {
        return self::tryFrom($snapshot['target_type'] ?? '') ?? self::Maximize;
    }

    /**
     * Plain-language direction, for staff who do not read the ≥ / ≤ glyphs.
     */
    public function directionLabel(): string
    {
        return match ($this) {
            self::Maximize => 'Makin besar makin baik',
            self::Minimize => 'Makin kecil makin baik',
        };
    }

    public function directionArrow(): string
    {
        return match ($this) {
            self::Maximize => '↑',
            self::Minimize => '↓',
        };
    }

    /**
     * Dense form for chips and table cells, e.g. "≤ 2%".
     */
    public function targetLabel(float $target, string $suffix = '%'): string
    {
        return $this->symbol().' '.self::formatValue($target).$suffix;
    }

    /**
     * Plain-language form, e.g. "maksimal 2%" / "minimal 85%".
     */
    public function targetPhrase(float $target, string $suffix = '%'): string
    {
        $word = match ($this) {
            self::Maximize => 'minimal',
            self::Minimize => 'maksimal',
        };

        return $word.' '.self::formatValue($target).$suffix;
    }

    /**
     * Verdict sentence tying the achieved value back to the target, e.g.
     * "2% masih di bawah batas maksimal 2%".
     */
    public function explain(float $value, float $target, string $suffix = '%'): string
    {
        $valueText = self::formatValue($value).$suffix;
        $targetText = $this->targetPhrase($target, $suffix);

        if ($this->isAchieved($value, $target)) {
            $relation = match ($this) {
                self::Maximize => 'sudah memenuhi target',
                self::Minimize => 'masih di bawah batas',
            };
        } else {
            $relation = match ($this) {
                self::Maximize => 'masih di bawah target',
                self::Minimize => 'melebihi batas',
            };
        }

        return "{$valueText} {$relation} {$targetText}";
    }

    /**
     * Shows the arithmetic behind the value, so staff can see how numerator and
     * denominator produce the percentage they are being judged on.
     */
    public function explainWithFraction(float $numerator, float $denominator, float $value, float $target, string $suffix = '%'): string
    {
        $n = self::formatValue($numerator);
        $d = self::formatValue($denominator);

        return "{$n} dari {$d} = ".$this->explain($value, $target, $suffix);
    }

    public static function formatValue(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
