<?php

namespace App\Filament\Admin\Pages\LaporanRS;

use App\Filament\Admin\Pages\BaseLaporanRs;

class LaporanInm extends BaseLaporanRs
{
    protected static ?string $navigationLabel = 'Nasional (INM)';

    protected static ?string $title = 'Laporan Nasional (INM)';

    protected static ?string $slug = 'laporan-rs/inm';

    protected string $layerFilter = 'nasional';

    protected static ?int $navigationSort = 1;
}
