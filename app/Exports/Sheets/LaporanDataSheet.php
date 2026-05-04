<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanDataSheet implements FromArray, WithTitle, WithHeadings, ShouldAutoSize, WithStyles
{
    public function __construct(
        private array $columns,
        private array $tableData,
        private bool $isRs = false,
    ) {}

    public function title(): string
    {
        return 'DATA';
    }

    public function headings(): array
    {
        return array_merge(['Kode', 'Judul Indikator', 'Target'], $this->columns, ['Akumulasi (%)', 'Status']);
    }

    public function array(): array
    {
        $rows = [];

        foreach ($this->tableData as $row) {
            $dataRow = [
                $row['kode'],
                $row['judul'],
                $row['target_label'],
            ];

            foreach ($this->columns as $monthLabel) {
                $monthIndex = array_search($monthLabel, ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des']) + 1;
                $bulanan = $row['data_bulanan'][$monthIndex] ?? null;
                $dataRow[] = $bulanan && $bulanan['capaian_persen'] !== null
                    ? $bulanan['capaian_persen']
                    : null;
            }

            $dataRow[] = $row['akumulasi_capaian'];
            $dataRow[] = $row['akumulasi_status'] ?? '-';

            $rows[] = $dataRow;

            if ($this->isRs && !empty($row['units'])) {
                foreach ($row['units'] as $unit) {
                    $unitRow = ['', '  └ ' . $unit['unit_name'], ''];

                    foreach ($this->columns as $monthLabel) {
                        $monthIndex = array_search($monthLabel, ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des']) + 1;
                        $bulanan = $unit['data_bulanan'][$monthIndex] ?? null;
                        $unitRow[] = $bulanan && $bulanan['capaian_persen'] !== null
                            ? $bulanan['capaian_persen']
                            : null;
                    }

                    $unitRow[] = $unit['akumulasi_capaian'];
                    $unitRow[] = $unit['akumulasi_status'] ?? '-';
                    $rows[] = $unitRow;
                }
            }
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(3 + count($this->columns) + 2);
        $lastRow = $sheet->getHighestRow();

        // Header style
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
        ]);

        // Color status cells
        $statusCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(3 + count($this->columns) + 2);
        for ($row = 2; $row <= $lastRow; $row++) {
            $status = $sheet->getCell("{$statusCol}{$row}")->getValue();
            if ($status === 'Tercapai') {
                $sheet->getStyle("{$statusCol}{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'd1fae5']],
                    'font' => ['color' => ['rgb' => '065f46']],
                ]);
            } elseif ($status === 'Tidak Tercapai') {
                $sheet->getStyle("{$statusCol}{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'fee2e2']],
                    'font' => ['color' => ['rgb' => '991b1b']],
                ]);
            }
        }

        // Number format for month and akumulasi columns
        $firstMonthCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(4);
        $lastMonthCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(3 + count($this->columns) + 1);
        $sheet->getStyle("{$firstMonthCol}2:{$lastMonthCol}{$lastRow}")->getNumberFormat()->setFormatCode('0.00');

        return [];
    }
}
