<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

class LaporanTrendSheet implements FromArray, WithTitle, WithCharts, ShouldAutoSize
{
    public function __construct(
        private array $columns,
        private array $tableData,
    ) {}

    public function title(): string
    {
        return 'TREND';
    }

    public function array(): array
    {
        // Row 1: headers [Kode, Judul, ...months]
        // Row 2..n: indicator data (numeric capaian_persen)
        $rows = [array_merge(['Kode', 'Judul'], $this->columns)];

        foreach ($this->tableData as $row) {
            $dataRow = [$row['kode'], $row['judul']];

            foreach ($this->columns as $monthLabel) {
                $monthIndex = array_search($monthLabel, ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des']) + 1;
                $bulanan = $row['data_bulanan'][$monthIndex] ?? null;
                $dataRow[] = $bulanan && $bulanan['capaian_persen'] !== null ? $bulanan['capaian_persen'] : null;
            }

            $rows[] = $dataRow;
        }

        return $rows;
    }

    public function charts(): Chart
    {
        $indicatorCount = count($this->tableData);
        $monthCount = count($this->columns);

        if ($indicatorCount === 0 || $monthCount === 0) {
            // Empty placeholder chart
            $series = new DataSeries(DataSeries::TYPE_LINECHART, DataSeries::GROUPING_STANDARD, [0], [], [], []);
            return new Chart('trend', new Title('Tren Capaian'), new Legend(), new PlotArea(null, [$series]));
        }

        $lastMonthCol = Coordinate::stringFromColumnIndex(2 + $monthCount);

        // Categories: month names in row 1 (columns C onwards)
        $categories = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "TREND!\$C\$1:\${$lastMonthCol}\$1", null, $monthCount),
        ];

        $plotLabels = [];
        $plotValues = [];

        for ($i = 0; $i < $indicatorCount; $i++) {
            $rowIdx = $i + 2; // data starts at row 2
            $plotLabels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "TREND!\$A\${$rowIdx}", null, 1);
            $plotValues[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "TREND!\$C\${$rowIdx}:\${$lastMonthCol}\${$rowIdx}", null, $monthCount);
        }

        $series = new DataSeries(
            DataSeries::TYPE_LINECHART,
            DataSeries::GROUPING_STANDARD,
            range(0, $indicatorCount - 1),
            $plotLabels,
            $categories,
            $plotValues
        );

        $plot = new PlotArea(null, [$series]);
        $legend = new Legend(Legend::POSITION_RIGHT, null, false);
        $chart = new Chart('trend-chart', new Title('Tren Capaian Indikator (%)'), $legend, $plot);

        // Place chart below the data table
        $chartTopRow = $indicatorCount + 3;
        $chart->setTopLeftPosition('A' . $chartTopRow);
        $chart->setBottomRightPosition($lastMonthCol . ($chartTopRow + 20));

        return $chart;
    }
}
