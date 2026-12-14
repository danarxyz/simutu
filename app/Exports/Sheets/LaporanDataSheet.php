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
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanDataSheet implements FromArray, ShouldAutoSize, WithCharts, WithStyles, WithTitle
{
    private static array $MONTH_MAP = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

    // Column layout (1-based):
    // 1=No, 2=Nama, 3=Target(label), 4=Target%(hidden), 5..4+n=months, 4+n+1=Rata-rata
    private function colIdx(string $key): int
    {
        $n = count($this->columns);

        return match ($key) {
            'no' => 1,
            'nama' => 2,
            'target_lbl' => 3,
            'target_pct' => 4, // hidden — chart reference only
            'month_first' => 5,
            'month_last' => 4 + $n,
            'akumulasi' => 4 + $n + 1,
            'total' => 4 + $n + 1,
        };
    }

    // populated during array(), consumed during styles() and charts()
    private array $rowMeta = [];          // row_number => ['target_value' => float|null, 'minimize' => bool]

    private array $groupRanges = [];      // [[startRow, endRow], ...] per indicator group

    private int $chartDataStartRow = 0; // first row of hidden chart-data block (indicator-only)

    /** Satuan satu baris laporan; baris lama tanpa satuan dibaca sebagai persentase. */
    private static function satuan(array $row): SatuanPengukur
    {
        return SatuanPengukur::fromNullable($row['satuan'] ?? null);
    }

    private int $totalRows = 0;         // total rows written including chart-data block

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
        $totalCols = $this->colIdx('total');
        $blank = array_fill(0, $totalCols, null);
        $unitName = $this->meta['unit_name'] ?? null;
        $periodeLabel = $this->meta['periode_label'] ?? '';

        $layerTitles = [
            'nasional' => 'REKAPITULASI PENCAPAIAN INDIKATOR MUTU NASIONAL (INM)',
            'prioritas_rs' => 'REKAPITULASI PENCAPAIAN INDIKATOR MUTU PRIORITAS RUMAH SAKIT (IMPRS)',
            'prioritas_unit' => 'REKAPITULASI PENCAPAIAN INDIKATOR MUTU PRIORITAS UNIT (IMP-Unit)',
        ];
        $layer = $this->meta['layer'] ?? 'nasional';
        $titleText = $this->isRs
            ? ($layerTitles[$layer] ?? 'REKAPITULASI PENCAPAIAN INDIKATOR MUTU RUMAH SAKIT')
            : 'PENCAPAIAN INDIKATOR MUTU UNIT'.($unitName ? ' '.strtoupper($unitName) : '');

        $rows = [];
        $rows[] = array_replace($blank, [0 => $titleText]);
        $rows[] = array_replace($blank, [0 => 'RSU PRIMA MEDIKA']);
        $rows[] = array_replace($blank, [0 => $periodeLabel]);
        $rows[] = $blank;

        // Row 5: top header (col 4 = hidden target_pct for chart)
        $header5 = ['No', 'Nama Indikator', 'Target', null];
        $monthCount = count($this->columns);
        if ($monthCount > 0) {
            $header5[] = 'Bulan';
            for ($m = 1; $m < $monthCount; $m++) {
                $header5[] = null;
            }
        }
        // Jumlah kejadian/hari dijumlahkan, bukan dirata-ratakan.
        $adaHitungan = collect($this->tableData)->contains(fn (array $row): bool => self::satuan($row)->isAbsolute());
        $header5[] = $adaHitungan ? 'Rata-rata / Jumlah' : 'Rata-rata';
        $rows[] = $header5;

        // Row 6: month sub-headers
        $header6 = [null, null, null, null];
        foreach ($this->columns as $col) {
            $header6[] = $col;
        }
        $header6[] = null;
        $rows[] = $header6;

        // Data rows starting at row 7
        $currentRow = 7;
        foreach ($this->tableData as $i => $row) {
            $targetValue = $row['target_value'] !== null ? (float) $row['target_value'] : null;
            $minimize = str_contains($row['target_label'] ?? '', '≤');

            $dataRow = [
                $i + 1,
                $row['judul'],
                $row['target_label'],
                $targetValue, // col 4 hidden — chart reference
            ];

            foreach ($this->columns as $monthLabel) {
                $monthIndex = (array_search($monthLabel, self::$MONTH_MAP) ?: 0) + 1;
                $bulanan = $row['data_bulanan'][$monthIndex] ?? null;
                $dataRow[] = ($bulanan && $bulanan['capaian_persen'] !== null)
                    ? round($bulanan['capaian_persen'], 2)
                    : null;
            }

            $dataRow[] = $row['akumulasi_capaian'] !== null ? round($row['akumulasi_capaian'], 2) : null;
            $rows[] = $dataRow;

            $groupStart = $currentRow;
            $this->rowMeta[$currentRow++] = ['target_value' => $targetValue, 'minimize' => $minimize, 'satuan' => self::satuan($row)];
            // Unit breakdown is no longer needed on RS-level Excel reports

            $this->groupRanges[] = [$groupStart, $currentRow - 1];
        }

        // RS mode: hidden chart-data block — indicator rows only, no sub-unit rows
        // Chart references this contiguous block instead of the interleaved main data
        if ($this->isRs && count($this->tableData) > 0) {
            $rows[] = array_fill(0, $this->colIdx('total'), null); // blank separator
            $currentRow++; // skip separator row

            $this->chartDataStartRow = $currentRow;
            foreach ($this->tableData as $row) {
                $targetValue = $row['target_value'] !== null ? (float) $row['target_value'] : null;
                $akku = $row['akumulasi_capaian'] !== null ? round($row['akumulasi_capaian'], 2) : null;
                $chartRow = [null, $row['judul'], null, $targetValue];
                array_push($chartRow, ...array_fill(0, count($this->columns), null));
                $chartRow[] = $akku;
                $rows[] = $chartRow;
                $currentRow++;
            }
        }

        $this->totalRows = $currentRow - 1;

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Times New Roman');

        $lastColIdx = $this->colIdx('total');
        $lastColLetter = Coordinate::stringFromColumnIndex($lastColIdx);
        $lastRow = $sheet->getHighestRow();

        // Merge title rows
        foreach ([1, 2, 3] as $r) {
            $sheet->mergeCells("A{$r}:{$lastColLetter}{$r}");
        }
        $sheet->getStyle('A1:A3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        foreach ([1, 2, 3] as $r) {
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        // Two-row header (rows 5-6)
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 12],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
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

        // target_pct column must NOT use setVisible(false) — Excel drops data labels from hidden columns
        // even with plotVisOnly=0. Use near-zero width to hide from user while keeping it readable by chart.
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($this->colIdx('target_pct')))->setWidth(0.5);

        // Col B width
        $sheet->getColumnDimension('B')->setAutoSize(false)->setWidth(30);

        // Merge "Bulan" across month columns in row 5
        if (count($this->columns) > 0) {
            $monthFirstLetter = Coordinate::stringFromColumnIndex($this->colIdx('month_first'));
            $monthLastLetter = Coordinate::stringFromColumnIndex($this->colIdx('month_last'));
            $sheet->mergeCells("{$monthFirstLetter}5:{$monthLastLetter}5");
        }

        // Number format + height + vertical center for data rows
        if ($lastRow >= 7) {
            $monthFirstCol = Coordinate::stringFromColumnIndex($this->colIdx('month_first'));
            $akkuCol = Coordinate::stringFromColumnIndex($this->colIdx('akumulasi'));
            $sheet->getStyle("{$monthFirstCol}7:{$akkuCol}{$lastRow}")
                ->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle("A7:{$lastColLetter}{$lastRow}")->applyFromArray([
                'font' => ['size' => 12],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            // Col B: left align + wrap (applied after general center to override)
            $sheet->getStyle('B7:B'.$lastRow)->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            // Bold: Target label (col C) + Rata-rata (last col)
            $sheet->getStyle("C7:C{$lastRow}")->applyFromArray(['font' => ['bold' => true]]);
            $sheet->getStyle("{$akkuCol}7:{$akkuCol}{$lastRow}")->applyFromArray(['font' => ['bold' => true]]);
            for ($r = 7; $r <= $lastRow; $r++) {
                $sheet->getRowDimension($r)->setRowHeight(32);
            }

            // Per-group: indicator row bold 12pt, sub-unit rows not-bold 11pt
            foreach ($this->groupRanges as [$groupStart, $groupEnd]) {
                $sheet->getStyle("A{$groupStart}:{$lastColLetter}{$groupStart}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12],
                ]);
                if ($groupEnd > $groupStart) {
                    $sheet->getStyle('A'.($groupStart + 1).":{$lastColLetter}{$groupEnd}")->applyFromArray([
                        'font' => ['bold' => false, 'size' => 11],
                    ]);
                }
            }
        }

        // Red font on month + rata-rata cells that miss target
        $monthFirstColIdx = $this->colIdx('month_first');
        $akkuColIdx = $this->colIdx('akumulasi');
        foreach ($this->rowMeta as $rowNum => $meta) {
            // Satuan selain persen ditulis di selnya supaya "3" tidak terbaca 3%.
            if ($meta['satuan'] !== SatuanPengukur::Persentase) {
                $first = Coordinate::stringFromColumnIndex($monthFirstColIdx);
                $last = Coordinate::stringFromColumnIndex($akkuColIdx);
                $sheet->getStyle("{$first}{$rowNum}:{$last}{$rowNum}")
                    ->getNumberFormat()->setFormatCode($meta['satuan']->excelFormat());
            }

            if ($meta['target_value'] === null) {
                continue;
            }
            $target = $meta['target_value'];
            $minimize = $meta['minimize'];
            for ($colIdx = $monthFirstColIdx; $colIdx <= $akkuColIdx; $colIdx++) {
                $colLetter = Coordinate::stringFromColumnIndex($colIdx);
                $value = $sheet->getCell("{$colLetter}{$rowNum}")->getValue();
                if ($value === null || $value === '') {
                    continue;
                }
                $missed = $minimize ? ((float) $value > $target) : ((float) $value < $target);
                if ($missed) {
                    $sheet->getStyle("{$colLetter}{$rowNum}")->applyFromArray([
                        'font' => ['color' => ['rgb' => 'dc2626']],
                    ]);
                }
            }
        }

        // Thin border for main table area only (not chart-data block)
        $mainLastRow = $this->chartDataStartRow > 0
            ? $this->chartDataStartRow - 2  // exclude blank separator + chart-data rows
            : $lastRow;
        if ($mainLastRow >= 6) {
            $sheet->getStyle("A5:{$lastColLetter}{$mainLastRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }

        // Bold outer border per indicator group
        foreach ($this->groupRanges as [$start, $end]) {
            $sheet->getStyle("A{$start}:{$lastColLetter}{$end}")->applyFromArray([
                'borders' => [
                    'outline' => [
                        'borderStyle' => Border::BORDER_MEDIUM,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }

        // Chart-data block rows must NOT be hidden (setVisible=false) — Excel drops data labels
        // from hidden rows even with plotVisOnly=0. Use height=0.1 to make them invisible to users.
        if ($this->chartDataStartRow > 0) {
            $indicatorCount = count($this->tableData);
            for ($r = $this->chartDataStartRow - 1; $r <= $this->chartDataStartRow + $indicatorCount - 1; $r++) {
                $sheet->getRowDimension($r)->setRowHeight(0.1);
            }
        }

        return [];
    }

    public function charts(): Chart
    {
        $indicatorCount = count($this->tableData);
        $lastDataRow = 6 + $indicatorCount; // header rows 1-6, data starts row 7

        if ($indicatorCount === 0) {
            $series = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, [0], [], [], []);

            return new Chart('bar', new Title('Capaian vs Target'), new Legend, new PlotArea(null, [$series]));
        }

        // Satu sumbu hanya boleh bersatuan bila semua indikatornya bersatuan sama.
        $satuanUnik = collect($this->tableData)->map(fn (array $row): SatuanPengukur => self::satuan($row))->unique()->values();
        $satuanTunggal = $satuanUnik->count() === 1 ? $satuanUnik->first() : null;
        $semuaPersen = $satuanTunggal === SatuanPengukur::Persentase
            && collect($this->tableData)->every(
                fn (array $row): bool => (float) ($row['akumulasi_capaian'] ?? 0) <= 100 && (float) ($row['target_value'] ?? 0) <= 100
            );
        $formatAngka = $satuanTunggal?->excelFormat() ?? 'General';

        $targetPctLetter = Coordinate::stringFromColumnIndex($this->colIdx('target_pct'));
        $akkuColLetter = Coordinate::stringFromColumnIndex($this->colIdx('akumulasi'));

        // RS mode: use hidden chart-data block (contiguous, indicator rows only)
        if ($this->isRs && $this->chartDataStartRow > 0) {
            $start = $this->chartDataStartRow;
            $end = $start + $indicatorCount - 1;
            $catRange = "DATA!\$B\${$start}:\$B\${$end}";
            $targetRange = "DATA!\${$targetPctLetter}\${$start}:\${$targetPctLetter}\${$end}";
            $akkuRange = "DATA!\${$akkuColLetter}\${$start}:\${$akkuColLetter}\${$end}";
        } else {
            $catRange = 'DATA!$B$7:$B$'.$lastDataRow;
            $targetRange = "DATA!\${$targetPctLetter}\$7:\${$targetPctLetter}\${$lastDataRow}";
            $akkuRange = "DATA!\${$akkuColLetter}\$7:\${$akkuColLetter}\${$lastDataRow}";
        }

        $categories = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $catRange, null, $indicatorCount),
        ];

        $seriesTarget = new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            $targetRange,
            $formatAngka, $indicatorCount
        );
        $seriesTarget->setFillColor(new ChartColor('1e3a5f', null, ChartColor::EXCEL_COLOR_TYPE_RGB));

        $seriesCapaian = new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            $akkuRange,
            $formatAngka, $indicatorCount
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

        // Y-axis: 0–100%, gridlines every 25%. Satuan lain tidak berplafon 100, jadi ikut data.
        $yAxis = new Axis;
        $yAxis->setAxisOptionsProperties(
            Axis::AXIS_LABELS_NEXT_TO,
            null, null, null, null, null,
            '0', $semuaPersen ? '100' : null, $semuaPersen ? '25' : null,
        );
        $yAxis->setAxisNumberProperties($formatAngka);

        $majorGridlines = new GridLines;
        $majorGridlines->setLineColorProperties('e5e7eb', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
        $majorGridlines->setLineStyleProperty('width', 0.5);

        $dataLabelLayout = (new Layout)
            ->setShowLegendKey(false)
            ->setShowVal(true)
            ->setShowCatName(false)
            ->setShowSerName(false)
            ->setShowPercent(false)
            ->setShowBubbleSize(false)
            ->setDLblPos('outEnd')
            ->setNumFmtCode($formatAngka);
        $plot = new PlotArea($dataLabelLayout, [$series]);
        $legend = new Legend(Legend::POSITION_BOTTOM, null, false);
        $chart = new Chart(
            'bar-capaian',
            new Title($semuaPersen ? 'Capaian vs Target (%)' : 'Capaian vs Target'),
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

        $chartTopRow = ($this->totalRows > 0 ? $this->totalRows : $lastDataRow) + 2;
        $lastColLetter = Coordinate::stringFromColumnIndex($this->colIdx('total'));
        $chart->setTopLeftPosition('A'.$chartTopRow);
        $chart->setBottomRightPosition($lastColLetter.($chartTopRow + 20));

        return $chart;
    }
}
