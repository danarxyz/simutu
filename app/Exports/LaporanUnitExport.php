<?php

namespace App\Exports;

use App\Exports\Sheets\LaporanDataSheet;
use App\Exports\Sheets\LaporanTrendSheet;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LaporanUnitExport implements WithMultipleSheets
{
    use Exportable;

    public function __construct(
        private array $columns,
        private array $tableData,
        private array $meta = [],
    ) {}

    public function sheets(): array
    {
        return [
            new LaporanDataSheet($this->columns, $this->tableData, false, $this->meta),
            new LaporanTrendSheet($this->columns, $this->tableData, $this->meta),
        ];
    }
}
