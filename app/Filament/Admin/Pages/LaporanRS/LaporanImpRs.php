<?php

namespace App\Filament\Admin\Pages\LaporanRS;

use App\Filament\Admin\Pages\BaseLaporanRs;

class LaporanImpRs extends BaseLaporanRs
{
    protected static ?string $navigationLabel = 'Prioritas RS (IMP-RS)';

    protected static ?string $title = 'Laporan Prioritas RS (IMP-RS)';

    protected static ?string $slug = 'laporan-rs/imp-rs';

    protected string $layerFilter = 'prioritas_rs';

    protected static ?int $navigationSort = 2;
}
