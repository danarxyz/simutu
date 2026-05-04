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
    ) {}

    public function sheets(): array
    {
        return [
            new LaporanDataSheet($this->columns, $this->tableData, false),
            new LaporanTrendSheet($this->columns, $this->tableData),
        ];
    }
}
