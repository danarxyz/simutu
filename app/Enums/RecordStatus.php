<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RecordStatus: string implements HasColor, HasLabel
{
    case Pending   = 'pending';
    case Submitted = 'submitted';
    case Returned  = 'returned';
    case Reviewed  = 'reviewed';

    public function getLabel(): string
    {
        return match($this) {
            self::Pending   => 'Belum diisi',
            self::Submitted => 'Menunggu tinjauan',
            self::Returned  => 'Ada masukan',
            self::Reviewed  => 'Diverifikasi',
        };
    }

    public function getColor(): string
    {
        return match($this) {
            self::Pending   => 'warning',
            self::Submitted => 'info',
            self::Returned  => 'danger',
            self::Reviewed  => 'success',
        };
    }

    public function sortOrder(): int
    {
        return match($this) {
            self::Submitted => 1,
            self::Returned  => 2,
            self::Pending   => 3,
            self::Reviewed  => 4,
        };
    }
}
