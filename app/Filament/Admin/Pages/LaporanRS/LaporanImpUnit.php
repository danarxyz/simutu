<?php

namespace App\Filament\Admin\Pages\LaporanRS;

use App\Filament\Admin\Pages\BaseLaporanRs;

class LaporanImpUnit extends BaseLaporanRs
{
    protected static ?string $navigationLabel = 'Prioritas Unit (IMP-Unit)';

    protected static ?string $title = 'Laporan Prioritas Unit (IMP-Unit)';

    protected static ?string $slug = 'laporan-rs/imp-unit';

    protected string $layerFilter = 'prioritas_unit';

    protected static ?int $navigationSort = 3;
}
