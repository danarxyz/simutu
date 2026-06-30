<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ExportStatus: string implements HasColor, HasLabel
{
    case Processing = 'processing';
    case Ready      = 'ready';
    case Rendering  = 'rendering';
    case Signed     = 'signed';
    case Completed  = 'completed';
    case Failed     = 'failed';
    case Expired    = 'expired';
    case Superseded = 'superseded';

    public function getLabel(): string
    {
        return match($this) {
            self::Processing => 'Diproses',
            self::Ready      => 'Siap Unduh',
            self::Rendering  => 'Render TTD...',
            self::Signed     => 'Ditandatangani',
            self::Completed  => 'Selesai',
            self::Failed     => 'Gagal',
            self::Expired    => 'Kadaluarsa',
            self::Superseded => 'Digantikan',
        };
    }

    public function getColor(): string
    {
        return match($this) {
            self::Processing => 'warning',
            self::Ready      => 'success',
            self::Rendering  => 'warning',
            self::Signed     => 'primary',
            self::Completed  => 'success',
            self::Failed     => 'danger',
            self::Expired    => 'gray',
            self::Superseded => 'gray',
        };
    }
}
