<?php

namespace App\Exports\Sheets;

use App\Enums\SatuanPengukur;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\ChartColor;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\GridLines;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanTrendSheet implements FromArray, ShouldAutoSize, WithCharts, WithStyles, WithTitle
{
    private static array $MONTH_MAP = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    private const CHART_HEIGHT = 18; // blank rows reserved per chart

    private const DATA_ROWS = 2;  // Capaian + Target per indicator

    private const HEADER_ROWS = 1;  // column label row repeated per indicator

    private const BLOCK_SIZE = self::HEADER_ROWS + self::DATA_ROWS + self::CHART_HEIGHT;

    private const DATA_START = 5;  // first data row (indicator header doubles as global header)

    // Column layout (1-based): No | Nama | Keterangan | months... | Rata-rata
    private int $totalCols;

    public function __construct(
        private array $columns,
        private array $tableData,
        private array $meta = [],
    ) {
        $this->totalCols = 3 + count($columns) + 1;
    }

    public function title(): string
    {
        return 'TREND';
    }

    private function headerRow(int $i): int
    {
        return self::DATA_START + ($i * self::BLOCK_SIZE);
    }

    /** Row number (1-based) of Capaian row for indicator $i (0-based) */
    private function capaianRow(int $i): int
    {
        return $this->headerRow($i) + self::HEADER_ROWS;
    }

    public function array(): array
    {
        $blank = array_fill(0, $this->totalCols, null);
        $unitName = $this->meta['unit_name'] ?? null;
        $periodeLabel = $this->meta['periode_label'] ?? '';
        $layerTitles = [
            'nasional' => 'TREND INDIKATOR MUTU NASIONAL (INM)',
            'prioritas_rs' => 'TREND INDIKATOR MUTU PRIORITAS RUMAH SAKIT (IMPRS)',
            'prioritas_unit' => 'TREND INDIKATOR MUTU PRIORITAS UNIT (IMP-Unit)',
        ];
        $layer = $this->meta['layer'] ?? null;
        $titleText = $unitName
            ? 'TREND INDIKATOR MUTU UNIT '.strtoupper($unitName)
            : ($layerTitles[$layer] ?? 'TREND INDIKATOR MUTU RS PRIMA MEDIKA');

        $rows = [];
        $rows[] = array_replace($blank, [0 => $titleText]);        // Row 1
        $rows[] = array_replace($blank, [0 => 'RSU PRIMA MEDIKA']); // Row 2
        $rows[] = array_replace($blank, [0 => $periodeLabel]);      // Row 3
        $rows[] = $blank;                                            // Row 4

        // Per indicator: 1 header + 2 data rows + CHART_HEIGHT blank rows (chart floats here)
        // First indicator's header at row 5 serves as global header — no separate header row needed
        $colHeader = ['No', 'Nama Indikator', 'Keterangan'];
        foreach ($this->columns as $col) {
            $colHeader[] = $col;
        }

        foreach ($this->tableData as $i => $row) {
            $satuan = SatuanPengukur::fromNullable($row['satuan'] ?? null);
            $rows[] = [...$colHeader, $satuan->isAbsolute() ? 'Jumlah' : 'Rata-rata'];

            $capaianRow = [$i + 1, $row['judul'], 'Capaian'];
            $targetRow = ['', '', 'Target ('.$row['target_label'].')'];

            $monthValues = [];
            foreach ($this->columns as $monthLabel) {
                $monthIndex = (array_search($monthLabel, self::$MONTH_MAP) ?: 0) + 1;
                $bulanan = $row['data_bulanan'][$monthIndex] ?? null;
                $monthValues[] = ($bulanan && $bulanan['capaian_persen'] !== null)
                    ? round($bulanan['capaian_persen'], 2)
                    : null;
            }

            $validValues = array_filter($monthValues, fn ($v) => $v !== null);
            $avg = count($validValues) > 0
                ? round(array_sum($validValues) / ($satuan->isAbsolute() ? 1 : count($validValues)), 2)
                : null;
            $targetValue = $row['target_value'] !== null ? (float) $row['target_value'] : null;

            foreach ($monthValues as $v) {
                $capaianRow[] = $v;
                $targetRow[] = $targetValue;
            }
            $capaianRow[] = $avg;
            $targetRow[] = $targetValue;

            $rows[] = $capaianRow;
            $rows[] = $targetRow;

            // Blank rows so chart has space to float
            for ($b = 0; $b < self::CHART_HEIGHT; $b++) {
                $rows[] = $blank;
            }
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Times New Roman');

        $lastColLetter = Coordinate::stringFromColumnIndex($this->totalCols);

        // Merge title rows
        foreach ([1, 2, 3] as $r) {
            $sheet->mergeCells("A{$r}:{$lastColLetter}{$r}");
        }
        $sheet->getStyle('A1:A3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Col B width
        $sheet->getColumnDimension('B')->setAutoSize(false)->setWidth(30);

        // Header row (row 5)
        $sheet->getStyle("A5:{$lastColLetter}5")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Style each indicator's data rows
        $indicatorCount = count($this->tableData);
        $monthFirstCol = Coordinate::stringFromColumnIndex(4);
        $rataCol = Coordinate::stringFromColumnIndex($this->totalCols);

        $indicatorHeaderStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 12],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ];

        for ($i = 0; $i < $indicatorCount; $i++) {
            $hr = $this->headerRow($i);
            $cr = $this->capaianRow($i);
            $tr = $cr + 1;
            $satuan = SatuanPengukur::fromNullable($this->tableData[$i]['satuan'] ?? null);

            $sheet->getStyle("A{$hr}:{$lastColLetter}{$hr}")->applyFromArray($indicatorHeaderStyle);
            $sheet->getRowDimension($hr)->setRowHeight(16);
            $sheet->getRowDimension($cr)->setRowHeight(32);
            $sheet->getRowDimension($tr)->setRowHeight(32);
            $sheet->getStyle("A{$cr}:{$lastColLetter}{$tr}")->applyFromArray([
                'font' => ['size' => 12],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            // Col B: left align + wrap (applied after general center to override)
            $sheet->getStyle("B{$cr}:B{$tr}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $sheet->getStyle("C{$cr}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'b45309']],
            ]);
            $sheet->getStyle("A{$cr}:{$lastColLetter}{$cr}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'fffbeb']],
            ]);
            $sheet->getStyle("C{$tr}")->applyFromArray([
                'font' => ['color' => ['rgb' => '1e3a5f']],
            ]);
            $sheet->getStyle("A{$tr}:{$lastColLetter}{$tr}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'f0f4f8']],
            ]);
            $sheet->getStyle("{$monthFirstCol}{$cr}:{$rataCol}{$cr}")
                ->getNumberFormat()->setFormatCode($satuan === SatuanPengukur::Persentase ? '0.00' : $satuan->excelFormat());
            // Bold: Keterangan (col C) + Rata-rata (last col) for both data rows
            $sheet->getStyle("C{$cr}:C{$tr}")->applyFromArray(['font' => ['bold' => true]]);
            $sheet->getStyle("{$rataCol}{$cr}:{$rataCol}{$tr}")->applyFromArray(['font' => ['bold' => true]]);

            // Red font on capaian cells that miss target
            $row = $this->tableData[$i];
            $targetValue = $row['target_value'] !== null ? (float) $row['target_value'] : null;
            $minimize = str_contains($row['target_label'] ?? '', '≤');
            if ($targetValue !== null) {
                $monthCount = count($this->columns);
                $lastDataCol = 3 + $monthCount + 1; // include rata-rata col
                for ($colIdx = 4; $colIdx <= $lastDataCol; $colIdx++) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIdx);
                    $value = $sheet->getCell("{$colLetter}{$cr}")->getValue();
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $missed = $minimize ? ((float) $value > $targetValue) : ((float) $value < $targetValue);
                    if ($missed) {
                        $sheet->getStyle("{$colLetter}{$cr}")->applyFromArray([
                            'font' => ['color' => ['rgb' => 'dc2626']],
                        ]);
                    }
                }
            }

            // Thin border on all cells + bold outline around the indicator group
            $sheet->getStyle("A{$cr}:{$lastColLetter}{$tr}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                    'outline' => [
                        'borderStyle' => Border::BORDER_MEDIUM,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }

        // Header border
        $sheet->getStyle("A5:{$lastColLetter}5")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '1e3a5f'],
                ],
            ],
        ]);

        return [];
    }

    /** @return Chart[] */
    public function charts(): array
    {
        $indicatorCount = count($this->tableData);
        $monthCount = count($this->columns);

        if ($indicatorCount === 0 || $monthCount === 0) {
            return [];
        }

        $lastMonthCol = Coordinate::stringFromColumnIndex(3 + $monthCount);
        $chartLeft = 'A';
        $chartRight = Coordinate::stringFromColumnIndex($this->totalCols);
        $charts = [];

        for ($i = 0; $i < $indicatorCount; $i++) {
            $cr = $this->capaianRow($i); // Capaian row
            $tr = $cr + 1;              // Target row
            // Chart floats in the blank rows below
            $chartTopRow = $cr + self::DATA_ROWS;
            $chartBottomRow = $chartTopRow + self::CHART_HEIGHT - 1;
            $satuan = SatuanPengukur::fromNullable($this->tableData[$i]['satuan'] ?? null);
            $formatAngka = $satuan->excelFormat();

            $categories = [
                new DataSeriesValues(
                    DataSeriesValues::DATASERIES_TYPE_STRING,
                    "TREND!\$D\$5:\${$lastMonthCol}\$5",
                    null,
                    $monthCount
                ),
            ];

            // Capaian — amber, thick smooth line, circle markers with white border
            $seriesCapaian = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_NUMBER,
                "TREND!\$D\${$cr}:\${$lastMonthCol}\${$cr}",
                $formatAngka,
                $monthCount
            );
            $seriesCapaian->setLineColorProperties('d97706', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            $seriesCapaian->setLineStyleProperty('width', 2.5);
            $seriesCapaian->setSmoothLine(true);
            $seriesCapaian->setPointMarker('circle');
            $seriesCapaian->setPointSize(6);
            $seriesCapaian->getMarkerFillColor()->setColorProperties('d97706', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            $seriesCapaian->getMarkerBorderColor()->setColorProperties('ffffff', null, ChartColor::EXCEL_COLOR_TYPE_RGB);

            // Target — navy, thinner dashed line, square markers
            $seriesTarget = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_NUMBER,
                "TREND!\$D\${$tr}:\${$lastMonthCol}\${$tr}",
                $formatAngka,
                $monthCount
            );
            $seriesTarget->setLineColorProperties('1e3a5f', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            $seriesTarget->setLineStyleProperty('width', 1.5);
            $seriesTarget->setLineStyleProperty('dash', 'sysDash');
            $seriesTarget->setSmoothLine(false);
            $seriesTarget->setPointMarker('square');
            $seriesTarget->setPointSize(5);
            $seriesTarget->getMarkerFillColor()->setColorProperties('1e3a5f', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            $seriesTarget->getMarkerBorderColor()->setColorProperties('ffffff', null, ChartColor::EXCEL_COLOR_TYPE_RGB);

            $plotLabels = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "TREND!\$C\${$cr}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "TREND!\$C\${$tr}", null, 1),
            ];

            $dataSeries = new DataSeries(
                DataSeries::TYPE_LINECHART,
                DataSeries::GROUPING_STANDARD,
                [0, 1],
                $plotLabels,
                $categories,
                [$seriesCapaian, $seriesTarget]
            );

            // Dynamic Y-axis: fit range to actual data
            $row = $this->tableData[$i];
            $targetVal = $row['target_value'] !== null ? (float) $row['target_value'] : null;
            $dataValues = array_filter(
                array_map(fn ($m) => $m['capaian_persen'], $row['data_bulanan']),
                fn ($v) => $v !== null
            );
            if ($targetVal !== null) {
                $dataValues[] = $targetVal;
            }

            if (! empty($dataValues)) {
                $dataRange = max($dataValues) - min($dataValues);
                [$snap, $pad] = match (true) {
                    $dataRange < 5 => [1, 1],
                    $dataRange < 15 => [2, 2],
                    $dataRange < 30 => [5, 5],
                    default => [10, 10],
                };
                $yMin = 0;
                // Hanya persentase yang berplafon 100, dan itu pun bila datanya tidak melewatinya.
                $plafon = $satuan === SatuanPengukur::Persentase && max($dataValues) <= 100 ? 100 : PHP_INT_MAX;
                $yMax = min($plafon, (int) ceil(max($dataValues) / $snap) * $snap + $pad);
                if ($yMax - $yMin < $snap * 2) {
                    $yMax = min($plafon, $yMin + $snap * 2);
                }
                $yUnit = $snap;
            } else {
                [$yMin, $yMax, $yUnit] = [0, 100, 25];
            }

            $yAxis = new Axis;
            $yAxis->setAxisOptionsProperties(
                Axis::AXIS_LABELS_NEXT_TO,
                null, null, null, null, null,
                (string) $yMin,
                (string) $yMax,
                (string) $yUnit,
            );
            $yAxis->setAxisNumberProperties($formatAngka);

            $majorGridlines = new GridLines;
            $majorGridlines->setLineColorProperties('e5e7eb', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            $majorGridlines->setLineStyleProperty('width', 0.5);

            $indicatorName = $this->tableData[$i]['judul'] ?? ('Indikator '.($i + 1));
            $chart = new Chart(
                'trend-'.$i,
                new Title($indicatorName),
                new Legend(Legend::POSITION_BOTTOM, null, false),
                new PlotArea(null, [$dataSeries]),
                true,
                DataSeries::EMPTY_AS_GAP,
                null,
                null,
                null,
                $yAxis,
                $majorGridlines,
            );

            $chart->setTopLeftPosition($chartLeft.$chartTopRow);
            $chart->setBottomRightPosition($chartRight.$chartBottomRow);

            $charts[] = $chart;
        }

        return $charts;
    }
}
