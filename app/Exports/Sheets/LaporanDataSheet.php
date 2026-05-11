<?php

namespace App\Exports\Sheets;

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

class LaporanDataSheet implements FromArray, WithTitle, ShouldAutoSize, WithStyles, WithCharts
{
    private static array $MONTH_MAP = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

    // Column layout (1-based):
    // 1=No, 2=Nama, 3=Target(label), 4=Target%(hidden), 5..4+n=months, 4+n+1=Rata-rata
    private function colIdx(string $key): int
    {
        $n = count($this->columns);
        return match ($key) {
            'no'         => 1,
            'nama'       => 2,
            'target_lbl' => 3,
            'target_pct' => 4, // hidden — chart reference only
            'month_first'=> 5,
            'month_last' => 4 + $n,
            'akumulasi'  => 4 + $n + 1,
            'total'      => 4 + $n + 1,
        };
    }

    // populated during array(), consumed during styles()
    private array $rowMeta = []; // row_number => ['target_value' => float|null, 'minimize' => bool]

    public function __construct(
        private array $columns,
        private array $tableData,
        private bool $isRs = false,
        private array $meta = [],
    ) {}

    public function title(): string
    {
        return 'DATA';
    }

    public function array(): array
    {
        $totalCols    = $this->colIdx('total');
        $blank        = array_fill(0, $totalCols, null);
        $unitName     = $this->meta['unit_name'] ?? null;
        $periodeLabel = $this->meta['periode_label'] ?? '';

        $titleText = $this->isRs
            ? 'REKAPITULASI PENCAPAIAN INDIKATOR MUTU RUMAH SAKIT'
            : 'PENCAPAIAN INDIKATOR MUTU UNIT' . ($unitName ? ' ' . strtoupper($unitName) : '');

        $rows   = [];
        $rows[] = array_replace($blank, [0 => $titleText]);
        $rows[] = array_replace($blank, [0 => 'RSU PRIMA MEDIKA']);
        $rows[] = array_replace($blank, [0 => $periodeLabel]);
        $rows[] = $blank;

        // Row 5: top header (col 4 = hidden target_pct for chart)
        $header5    = ['No', 'Nama Indikator', 'Target', null];
        $monthCount = count($this->columns);
        if ($monthCount > 0) {
            $header5[] = 'Bulan';
            for ($m = 1; $m < $monthCount; $m++) {
                $header5[] = null;
            }
        }
        $header5[] = 'Rata-rata';
        $rows[]    = $header5;

        // Row 6: month sub-headers
        $header6 = [null, null, null, null];
        foreach ($this->columns as $col) {
            $header6[] = $col;
        }
        $header6[] = null;
        $rows[]    = $header6;

        // Data rows starting at row 7
        $currentRow = 7;
        foreach ($this->tableData as $i => $row) {
            $targetValue = $row['target_value'] !== null ? (float) $row['target_value'] : null;
            $minimize    = str_contains($row['target_label'] ?? '', '≤');

            $dataRow = [
                $i + 1,
                $row['judul'],
                $row['target_label'],
                $targetValue, // col 4 hidden — chart reference
            ];

            foreach ($this->columns as $monthLabel) {
                $monthIndex = (array_search($monthLabel, self::$MONTH_MAP) ?: 0) + 1;
                $bulanan    = $row['data_bulanan'][$monthIndex] ?? null;
                $dataRow[]  = ($bulanan && $bulanan['capaian_persen'] !== null)
                    ? round($bulanan['capaian_persen'], 2)
                    : null;
            }

            $dataRow[] = $row['akumulasi_capaian'] !== null ? round($row['akumulasi_capaian'], 2) : null;
            $rows[]    = $dataRow;

            $this->rowMeta[$currentRow++] = ['target_value' => $targetValue, 'minimize' => $minimize];

            if ($this->isRs && !empty($row['units'])) {
                foreach ($row['units'] as $unit) {
                    $unitRow = ['', '  └ ' . $unit['unit_name'], '', null];
                    foreach ($this->columns as $monthLabel) {
                        $monthIndex = (array_search($monthLabel, self::$MONTH_MAP) ?: 0) + 1;
                        $bulanan    = $unit['data_bulanan'][$monthIndex] ?? null;
                        $unitRow[]  = ($bulanan && $bulanan['capaian_persen'] !== null)
                            ? round($bulanan['capaian_persen'], 2)
                            : null;
                    }
                    $unitRow[] = $unit['akumulasi_capaian'] !== null ? round($unit['akumulasi_capaian'], 2) : null;
                    $rows[]    = $unitRow;

                    $this->rowMeta[$currentRow++] = ['target_value' => $targetValue, 'minimize' => $minimize];
                }
            }
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColIdx    = $this->colIdx('total');
        $lastColLetter = Coordinate::stringFromColumnIndex($lastColIdx);
        $lastRow       = $sheet->getHighestRow();

        // Merge title rows
        foreach ([1, 2, 3] as $r) {
            $sheet->mergeCells("A{$r}:{$lastColLetter}{$r}");
        }
        $sheet->getStyle('A1:A3')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        foreach ([1, 2, 3] as $r) {
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        // Two-row header (rows 5-6)
        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ];
        $sheet->getStyle("A5:{$lastColLetter}6")->applyFromArray($headerStyle);
        $sheet->getRowDimension(5)->setRowHeight(18);
        $sheet->getRowDimension(6)->setRowHeight(16);

        // Merge fixed columns vertically (rows 5-6): No, Nama, Target
        foreach ([1, 2, 3] as $col) {
            $letter = Coordinate::stringFromColumnIndex($col);
            $sheet->mergeCells("{$letter}5:{$letter}6");
        }
        // Merge Rata-rata vertically
        $akkuLetter = Coordinate::stringFromColumnIndex($this->colIdx('akumulasi'));
        $sheet->mergeCells("{$akkuLetter}5:{$akkuLetter}6");

        // Hide target_pct column — visible to chart (plotVisibleOnly=false), hidden from user
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($this->colIdx('target_pct')))->setVisible(false);

        // Merge "Bulan" across month columns in row 5
        if (count($this->columns) > 0) {
            $monthFirstLetter = Coordinate::stringFromColumnIndex($this->colIdx('month_first'));
            $monthLastLetter  = Coordinate::stringFromColumnIndex($this->colIdx('month_last'));
            $sheet->mergeCells("{$monthFirstLetter}5:{$monthLastLetter}5");
        }

        // Number format: months + Rata-rata — data starts row 7
        if ($lastRow >= 7) {
            $monthFirstCol = Coordinate::stringFromColumnIndex($this->colIdx('month_first'));
            $akkuCol       = Coordinate::stringFromColumnIndex($this->colIdx('akumulasi'));
            $sheet->getStyle("{$monthFirstCol}7:{$akkuCol}{$lastRow}")
                ->getNumberFormat()->setFormatCode('0.00');
        }

        // Red font on month + rata-rata cells that miss target
        $monthFirstColIdx = $this->colIdx('month_first');
        $akkuColIdx       = $this->colIdx('akumulasi');
        foreach ($this->rowMeta as $rowNum => $meta) {
            if ($meta['target_value'] === null) {
                continue;
            }
            $target   = $meta['target_value'];
            $minimize = $meta['minimize'];
            for ($colIdx = $monthFirstColIdx; $colIdx <= $akkuColIdx; $colIdx++) {
                $colLetter = Coordinate::stringFromColumnIndex($colIdx);
                $value     = $sheet->getCell("{$colLetter}{$rowNum}")->getValue();
                if ($value === null || $value === '') {
                    continue;
                }
                $missed = $minimize ? ((float) $value > $target) : ((float) $value < $target);
                if ($missed) {
                    $sheet->getStyle("{$colLetter}{$rowNum}")->applyFromArray([
                        'font' => ['color' => ['rgb' => 'dc2626'], 'bold' => true],
                    ]);
                }
            }
        }

        // Thin border for table area
        if ($lastRow >= 6) {
            $sheet->getStyle("A5:{$lastColLetter}{$lastRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['rgb' => 'CCCCCC'],
                    ],
                ],
            ]);
        }

        return [];
    }

    public function charts(): Chart
    {
        $indicatorCount = count($this->tableData);
        $lastDataRow    = 6 + $indicatorCount; // header rows 1-6, data starts row 7

        if ($indicatorCount === 0) {
            $series = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, [0], [], [], []);
            return new Chart('bar', new Title('Capaian vs Target'), new Legend(), new PlotArea(null, [$series]));
        }

        $targetPctLetter = Coordinate::stringFromColumnIndex($this->colIdx('target_pct'));
        $akkuColLetter   = Coordinate::stringFromColumnIndex($this->colIdx('akumulasi'));

        $categories = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, 'DATA!$B$7:$B$' . $lastDataRow, null, $indicatorCount),
        ];

        $seriesTarget = new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            "DATA!\${$targetPctLetter}\$7:\${$targetPctLetter}\${$lastDataRow}",
            null, $indicatorCount
        );
        $seriesTarget->setFillColor(new ChartColor('1e3a5f', null, ChartColor::EXCEL_COLOR_TYPE_RGB));

        $seriesCapaian = new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            "DATA!\${$akkuColLetter}\$7:\${$akkuColLetter}\${$lastDataRow}",
            null, $indicatorCount
        );
        $seriesCapaian->setFillColor(new ChartColor('d97706', null, ChartColor::EXCEL_COLOR_TYPE_RGB));

        $plotLabels = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, null, null, 1, ['Target']),
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, null, null, 1, ['Capaian']),
        ];

        $series = new DataSeries(
            DataSeries::TYPE_BARCHART,
            DataSeries::GROUPING_CLUSTERED,
            [0, 1],
            $plotLabels,
            $categories,
            [$seriesTarget, $seriesCapaian]
        );

        // Y-axis: 0–100%, gridlines every 25%
        $yAxis = new Axis();
        $yAxis->setAxisOptionsProperties(
            Axis::AXIS_LABELS_NEXT_TO,
            null, null, null, null, null,
            '0', '100', '25',
        );

        $majorGridlines = new GridLines();
        $majorGridlines->setLineColorProperties('e5e7eb', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
        $majorGridlines->setLineStyleProperty('width', 0.5);

        $plot   = new PlotArea(null, [$series]);
        $legend = new Legend(Legend::POSITION_BOTTOM, null, false);
        $chart  = new Chart(
            'bar-capaian',
            new Title('Capaian vs Target (%)'),
            $legend,
            $plot,
            false, // plotVisibleOnly=false — allow chart to read hidden col D (target_pct)
            DataSeries::EMPTY_AS_GAP,
            null,
            null,
            null,
            $yAxis,
            $majorGridlines,
        );

        $chartTopRow = $lastDataRow + 2;
        $lastColLetter = Coordinate::stringFromColumnIndex($this->colIdx('total'));
        $chart->setTopLeftPosition('A' . $chartTopRow);
        $chart->setBottomRightPosition($lastColLetter . ($chartTopRow + 20));

        return $chart;
    }
}
