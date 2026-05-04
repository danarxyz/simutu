<?php

namespace App\Exports;

use App\Exports\Sheets\LaporanDataSheet;
use App\Exports\Sheets\LaporanTrendSheet;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LaporanRsExport implements WithMultipleSheets
{
    use Exportable;

    public function __construct(
        private array $columns,
        private array $tableData,
    ) {}

    public function sheets(): array
    {
        return [
            new LaporanDataSheet($this->columns, $this->tableData, true),
            new LaporanTrendSheet($this->columns, $this->tableData),
        ];
    }
}
