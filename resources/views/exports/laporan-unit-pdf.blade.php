<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Indikator Mutu Unit</title>
<style>
    @page { size: A4 landscape; margin: 14mm 16mm; }

    * { margin: 0; padding: 0; box-sizing: border-box;
        -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 13px; color: #000; }

    /* ===== PAGE BREAKS ===== */
    .section-2, .section-3 { page-break-before: always; break-before: page; }
    .indicator-block { page-break-inside: avoid; break-inside: avoid; }
    .main-table .row-n {
        page-break-inside: avoid; break-inside: avoid;
        page-break-after: avoid; break-after: avoid-page;
    }
    .main-table .row-d {
        page-break-inside: avoid; break-inside: avoid;
        page-break-before: avoid; break-before: avoid-page;
    }

    /* ===== SECTION 1: FISIO TABLE ===== */
    .page-header { border: 1.5px solid #000; }
    .header-top {
        display: flex; align-items: center;
        padding: 14px 18px; border-bottom: 1.5px solid #000; gap: 16px;
    }
    .header-logo { width: 84px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
    .header-logo img {
        width: 84px;
        height: 84px;
        object-fit: contain;
        display: block;
    }
    .header-title { flex: 1; text-align: center; font-size: 14px; font-weight: bold; line-height: 1.7; }
    .header-form { font-size: 12px; text-align: right; align-self: flex-start; white-space: nowrap; }

    .header-unit-row { display: flex; }
    .header-unit-name {
        flex: 1; padding: 10px 18px; font-size: 16px; font-weight: bold;
        letter-spacing: 0.5px; border-right: 1.5px solid #000;
        display: flex; align-items: center;
    }
    .header-period { padding: 10px 18px; min-width: 170px; }
    .header-period table { border: none; }
    .header-period td { padding: 3px 4px; font-size: 13px; }

    .main-table { width: 100%; border-collapse: collapse; border: 1.5px solid #000; border-top: 0; }
    .main-table th {
        font-weight: bold; font-size: 12px; text-align: center;
        padding: 10px 8px; border: 1px solid #000; vertical-align: middle; line-height: 1.35;
    }
    .main-table td { font-size: 12px; padding: 10px 8px; border: 1px solid #000; vertical-align: middle; line-height: 1.35; }

    .col-no { width: 22px; text-align: center; }
    .col-judul { width: 120px; }
    .col-nd-letter { width: 14px; text-align: center; font-weight: bold; }
    .col-hasil { width: 44px; text-align: center; }
    .col-capaian { width: 58px; text-align: center; font-weight: bold; font-size: 14px; }
    .col-standar { width: 58px; text-align: center; font-weight: bold; }

    /* ===== TTD ===== */
    .nd-legend { font-size: 10px; color: #444; margin: 4px 0 10px; }
    .ttd-wrapper {
        border: 1.5px solid #000; padding: 14px 18px; margin-top: -1.5px;
        page-break-inside: avoid; break-inside: avoid;
    }
    .ttd-row { display: flex; justify-content: space-between; }
    .ttd-block { flex: 1; text-align: center; padding: 0 7px; font-size: 10.5px; }
    .ttd-block:not(:last-child) { border-right: 1px solid #ddd; }
    .ttd-role { font-weight: bold; margin-bottom: 4px; }
    .ttd-title { color: #444; margin-bottom: 8px; font-size: 10.5px; }
    .ttd-space { height: 72px; display: flex; align-items: center; justify-content: center; }
    .ttd-space img { max-height: 65px; max-width: 130px; object-fit: contain; mix-blend-mode: multiply; }
    .ttd-name { font-weight: bold; font-size: 10.5px; border-top: 1px solid #000; padding-top: 5px; margin-top: 5px; }
    .ttd-date { font-size: 11px; color: #444; margin-top: 3px; }

    /* ===== SECTION HEADERS (Section 2 & 3) ===== */
    .section-header {
        font-size: 15px; font-weight: bold; text-align: center;
        text-transform: uppercase; border-bottom: 1.5px solid #000;
        padding: 8px 0 6px; margin-bottom: 10px; letter-spacing: 0.3px;
    }
    .section-subheader {
        font-size: 13px; text-align: center; color: #444;
        margin-bottom: 10px; padding-bottom: 4px;
    }

    /* ===== SECTION 2: TREND CHARTS ===== */
    .indicator-block {
        border: 1px solid #ccc; padding: 12px; margin-bottom: 14px; border-radius: 2px;
    }
    .ind-title-bar {
        display: flex; justify-content: space-between; align-items: baseline;
        margin-bottom: 10px; padding-bottom: 5px; border-bottom: 1px solid #e0e0e0;
    }
    .ind-no-title { font-size: 13px; font-weight: bold; }
    .ind-standar { font-size: 12px; color: #555; }

    .trend-canvas { display: block; margin-bottom: 6px; }

    .data-table-mini { width: 100%; border-collapse: collapse; font-size: 11px; margin-top: 10px; }
    .data-table-mini th {
        background: #f0f0f0; border: 1px solid #ccc;
        padding: 5px 7px; text-align: center; font-size: 11px; line-height: 1.3;
    }
    .data-table-mini td { border: 1px solid #ddd; padding: 5px 7px; text-align: center; line-height: 1.3; }
    .data-table-mini .row-total { background: #f7f7f7; font-weight: bold; }
    .data-table-mini .row-label { text-align: left; font-weight: bold; background: #fafafa; }

    /* ===== PDSA ===== */
    .pdsa-block { margin-top: 10px; border: 1px solid #d1d5db; border-radius: 2px; }
    .pdsa-header {
        font-size: 11px; font-weight: bold; background: #f3f4f6;
        padding: 5px 8px; border-bottom: 1px solid #d1d5db;
        letter-spacing: 0.2px; color: #374151;
    }
    .pdsa-table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .pdsa-table td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; line-height: 1.4; }
    .pdsa-table tr:last-child td { border-bottom: none; }
    .pdsa-label { width: 60px; font-weight: bold; color: #374151; white-space: nowrap; border-right: 1px solid #e5e7eb; }
    .pdsa-empty { color: #9ca3af; font-style: italic; }

    /* ===== SECTION 3: BAR CHART ===== */
    .svg-chart { display: block; margin-bottom: 6px; }
    .bar-svg { display: block; margin-bottom: 14px; }
</style>
</head>
<body>

@php
    $allMonthAbbr = [
        'Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'Mei' => 5, 'Jun' => 6,
        'Jul' => 7, 'Ags' => 8, 'Sep' => 9, 'Okt' => 10, 'Nov' => 11, 'Des' => 12,
    ];
    $monthIndices = array_values(array_filter(
        array_map(fn($c) => $allMonthAbbr[$c] ?? null, $columns)
    ));
@endphp

{{-- ===== SECTION 1: FISIO TABLE ===== --}}
<div class="section-1">

    <div class="page-header">
        <div class="header-top">
            <div class="header-logo">
                @include('exports.partials.rs-logo')
            </div>
            <div class="header-title">
                PENGUMPULAN DATA INDIKATOR MUTU &amp; KESELAMATAN PASIEN<br>
                RS PRIMA MEDIKA DENPASAR
            </div>
            <div class="header-form">Form : {{ $formPrefix ?? '02' }}/{{ strtoupper($unitCode ?? 'UPM') }}/{{ $tahun }}</div>
        </div>
        <div class="header-unit-row">
            <div class="header-unit-name">{{ strtoupper($unitName ?? 'UNIT') }}</div>
            <div class="header-period">
                <table>
                    @foreach($periodeHeaderData as $headerRow)
                    <tr>
                        <td><strong>{{ $headerRow['label'] }}</strong></td>
                        <td>: {{ $headerRow['value'] }}</td>
                    </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>

    <table class="main-table">
        <thead>
            <tr>
                <th class="col-no" rowspan="2">NO</th>
                <th class="col-judul" rowspan="2">JUDUL INDIKATOR</th>
                <th colspan="3">NUMERATOR (N) &amp; DENOMINATOR (D)</th>
                <th class="col-capaian" rowspan="2">CAPAIAN</th>
                <th class="col-standar" rowspan="2">STANDAR</th>
            </tr>
            <tr>
                <th class="col-nd-letter">N/D</th>
                <th>Deskripsi</th>
                <th class="col-hasil">Nilai</th>
            </tr>
        </thead>
        <tbody>
            @forelse($tableData as $i => $row)
            @php
                $isBulanan = $periodeType === 'bulanan';
                $monthData = $isBulanan ? ($row['data_bulanan'][$dinamis] ?? null) : null;
                $displayN  = $isBulanan ? ($monthData['total_n'] ?? null) : $row['total_n'];
                $displayD  = $isBulanan ? ($monthData['total_d'] ?? null) : $row['total_d'];
                $capaian   = $isBulanan ? ($monthData['capaian_persen'] ?? null) : $row['akumulasi_capaian'];
                $rowSuffix = $row['satuan_suffix'] ?? '%';
                $capaianFmt = $capaian !== null
                    ? (($isBulanan ? ($monthData['capaian_label'] ?? null) : ($row['akumulasi_label'] ?? null))
                        ?? rtrim(rtrim(number_format($capaian, 2, ',', ''), '0'), ',') . $rowSuffix)
                    : '-';
                $targetVal  = $row['target_value'] !== null ? (float) $row['target_value'] : null;
                $isMinimize = str_contains($row['target_label'] ?? '', '≤');
                $isMissed   = $capaian !== null && $targetVal !== null && (
                    $isMinimize ? $capaian > $targetVal : $capaian < $targetVal
                );
                $fmtNum = fn($v) => $v === null ? '-'
                    : ($v == 0 ? '0' : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
            @endphp
            <tr class="row-n">
                <td class="col-no" rowspan="2" style="text-align:center; vertical-align:middle">{{ $i + 1 }}</td>
                <td class="col-judul" rowspan="2" style="vertical-align:middle">{{ $row['judul'] }}</td>
                <td class="col-nd-letter"><strong>N</strong></td>
                <td>{{ $row['numerator_desc'] ?? '' }}</td>
                <td class="col-hasil">{{ $fmtNum($displayN) }}</td>
                <td class="col-capaian" rowspan="2" style="vertical-align:middle;{{ $isMissed ? 'color:#dc2626;' : '' }}">{{ $capaianFmt }}</td>
                <td class="col-standar" rowspan="2" style="vertical-align:middle">{{ $row['target_label'] }}</td>
            </tr>
            <tr class="row-d">
                <td class="col-nd-letter"><strong>D</strong></td>
                <td>{{ $row['denominator_desc'] ?? '' }}</td>
                <td class="col-hasil">{{ ($row['is_absolute'] ?? false) ? '-' : $fmtNum($displayD) }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" style="text-align:center; padding:12px; color:#666;">
                    Tidak ada data indikator untuk periode ini.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="nd-legend">N = Numerator (pembilang) &middot; D = Denumerator (penyebut)</div>

    @if(!$hasCharts)
    <div class="ttd-wrapper">
        @include('exports.partials.laporan-unit-ttd')
    </div>
    @endif

</div>
{{-- END SECTION 1 --}}


@if($hasCharts)

{{-- ===== SECTION 2: TREND PER INDICATOR ===== --}}
<div class="section-2">
    <div class="section-header">
        TREN CAPAIAN MUTU INDIKATOR {{ strtoupper($unitName ?? '') }} {{ strtoupper($periodeLabel) }}
    </div>

    @foreach($tableData as $i => $row)
    <div class="indicator-block">
        <div class="ind-title-bar">
            <span class="ind-no-title">{{ $i + 1 }}. {{ $row['judul'] }}</span>
        </div>

        @php
            $svgW = 1000; $svgH = 210;
            $padL = 42; $padR = 15; $padT = 28; $padB = 58;
            $cW = $svgW - $padL - $padR;
            $cH = $svgH - $padT - $padB;
            $nPts = count($monthIndices);
            $xFn = fn($idx) => $padL + ($nPts > 1 ? ($idx / ($nPts - 1)) * $cW : $cW / 2);
            $chartSuffix = $row['satuan_suffix'] ?? '%';
            $chartPts = [];
            foreach ($monthIndices as $idx => $m) {
                $b = $row['data_bulanan'][$m] ?? null;
                $chartPts[$idx] = ($b && $b['capaian_persen'] !== null) ? (float)$b['capaian_persen'] : null;
            }
            $targetV = $row['target_value'];
            // Hanya persentase yang berplafon 100. Satuan lain harus ikut data;
            // skala tetap 0-100 membuat grafiknya menempel di garis dasar.
            $yMax = $chartSuffix !== '%'
                ? max(1, ceil(max(array_merge([(float)($targetV ?? 0)], array_map(fn($v) => (float)$v, array_filter($chartPts, fn($v) => $v !== null))) ?: [1]) * 1.2))
                : max(100, (int) ceil(max(array_merge([0.0], array_map('floatval', array_filter($chartPts, fn($v) => $v !== null)))) / 25) * 25);
            $yFn = fn($v) => $padT + $cH - (min(max($v, 0), $yMax) / $yMax) * $cH;
            $segs = []; $seg = [];
            foreach ($chartPts as $idx => $v) {
                if ($v !== null) { $seg[] = [$xFn($idx), $yFn($v), $v]; }
                else { if ($seg) { $segs[] = $seg; $seg = []; } }
            }
            if ($seg) $segs[] = $seg;
            $targetPx = $targetV !== null ? $yFn(min((float)$targetV, $yMax)) : null;
            $yTicks = array_map(fn($f) => round($yMax * $f, 2), [0, 0.25, 0.5, 0.75, 1]);
        @endphp
        <svg xmlns="http://www.w3.org/2000/svg" width="{{ $svgW }}" height="{{ $svgH }}" class="svg-chart" style="border:1px solid #e5e7eb; border-radius:3px;">
            <rect width="{{ $svgW }}" height="{{ $svgH }}" fill="white"/>
            {{-- Y grid + labels --}}
            @foreach($yTicks as $tick)
                @php $ty = $yFn($tick); @endphp
                <line x1="{{ $padL }}" y1="{{ $ty }}" x2="{{ $padL + $cW }}" y2="{{ $ty }}" stroke="#e5e7eb" stroke-width="1"/>
                <text x="{{ $padL - 5 }}" y="{{ $ty + 4 }}" font-size="11" font-family="Times New Roman,serif" fill="#6b7280" text-anchor="end">{{ rtrim(rtrim(number_format($tick, 2, '.', ''), '0'), '.') }}{{ ($row['is_absolute'] ?? false) ? '' : $chartSuffix }}</text>
            @endforeach
            {{-- Axes --}}
            <line x1="{{ $padL }}" y1="{{ $padT }}" x2="{{ $padL }}" y2="{{ $padT + $cH }}" stroke="#d1d5db" stroke-width="1.5"/>
            <line x1="{{ $padL }}" y1="{{ $padT + $cH }}" x2="{{ $padL + $cW }}" y2="{{ $padT + $cH }}" stroke="#d1d5db" stroke-width="1.5"/>
            {{-- X labels + tick marks --}}
            @foreach($columns as $ci => $col)
                <line x1="{{ $xFn($ci) }}" y1="{{ $padT + $cH }}" x2="{{ $xFn($ci) }}" y2="{{ $padT + $cH + 5 }}" stroke="#9ca3af" stroke-width="1.5"/>
                <text x="{{ $xFn($ci) }}" y="{{ $padT + $cH + 20 }}" font-size="12" font-family="Times New Roman,serif" fill="#374151" font-weight="bold" text-anchor="middle">{{ $col }}</text>
            @endforeach
            {{-- Drop lines from dots to x-axis --}}
            @foreach($chartPts as $idx => $v)
                @if($v !== null)
                    <line x1="{{ $xFn($idx) }}" y1="{{ $yFn($v) + 6 }}" x2="{{ $xFn($idx) }}" y2="{{ $padT + $cH }}" stroke="#d1d5db" stroke-width="1" stroke-dasharray="3,3"/>
                @endif
            @endforeach
            {{-- Target dashed line --}}
            @if($targetPx !== null)
                <line x1="{{ $padL }}" y1="{{ $targetPx }}" x2="{{ $padL + $cW }}" y2="{{ $targetPx }}" stroke="#1e3a5f" stroke-width="2" stroke-dasharray="6,4"/>
            @endif
            {{-- Capaian fill --}}
            @foreach($segs as $s)
                @if(count($s) >= 2)
                    @php
                        $firstX = $s[0][0]; $lastX = $s[count($s)-1][0]; $baseY = $padT + $cH;
                        $poly = $firstX.','.$baseY.' '.implode(' ', array_map(fn($p)=>$p[0].','.$p[1], $s)).' '.$lastX.','.$baseY;
                    @endphp
                    <polygon points="{{ $poly }}" fill="rgba(217,119,6,0.13)"/>
                @endif
            @endforeach
            {{-- Capaian line --}}
            @foreach($segs as $s)
                @if(count($s) >= 2)
                    <polyline points="{{ implode(' ', array_map(fn($p)=>$p[0].','.$p[1], $s)) }}" fill="none" stroke="#d97706" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                @endif
            @endforeach
            {{-- Capaian points + value labels --}}
            @foreach($segs as $s)
                @foreach($s as $p)
                    @php
                        $pLabel  = rtrim(rtrim(number_format($p[2], 2, ',', ''), '0'), ',') . $chartSuffix;
                        $pTVal   = $targetV !== null ? (float)$targetV : null;
                        $pIsMin  = str_contains($row['target_label'] ?? '', '≤');
                        $pMissed = $pTVal !== null && ($pIsMin ? $p[2] > $pTVal : $p[2] < $pTVal);
                        $dotColor   = $pMissed ? '#dc2626' : '#d97706';
                        $labelColor = $pMissed ? '#dc2626' : '#92400e';
                        $labelY  = $p[1] - 10;
                    @endphp
                    <circle cx="{{ $p[0] }}" cy="{{ $p[1] }}" r="5" fill="{{ $dotColor }}" stroke="white" stroke-width="2"/>
                    <text x="{{ $p[0] }}" y="{{ $labelY }}" font-size="10.5" font-family="Times New Roman,serif" fill="{{ $labelColor }}" font-weight="bold" text-anchor="middle">{{ $pLabel }}</text>
                @endforeach
            @endforeach
            {{-- Legend (tengah bawah) --}}
            @php $legY = $svgH - 10; @endphp
            @if($targetPx !== null)
                {{-- Dua item: Capaian + Target, centered bersama --}}
                <line x1="390" y1="{{ $legY }}" x2="410" y2="{{ $legY }}" stroke="#d97706" stroke-width="2.5"/>
                <circle cx="400" cy="{{ $legY }}" r="4.5" fill="#d97706" stroke="white" stroke-width="1.5"/>
                <text x="416" y="{{ $legY + 4 }}" font-size="11" font-family="Times New Roman,serif" fill="#374151">Capaian</text>
                <line x1="490" y1="{{ $legY }}" x2="510" y2="{{ $legY }}" stroke="#1e3a5f" stroke-width="2" stroke-dasharray="5,3"/>
                <text x="516" y="{{ $legY + 4 }}" font-size="11" font-family="Times New Roman,serif" fill="#374151">{{ $row['target_label'] ?? 'Target' }}</text>
            @else
                {{-- Satu item: Capaian saja, centered --}}
                <line x1="470" y1="{{ $legY }}" x2="490" y2="{{ $legY }}" stroke="#d97706" stroke-width="2.5"/>
                <circle cx="480" cy="{{ $legY }}" r="4.5" fill="#d97706" stroke="white" stroke-width="1.5"/>
                <text x="496" y="{{ $legY + 4 }}" font-size="11" font-family="Times New Roman,serif" fill="#374151">Capaian</text>
            @endif
        </svg>

        <table class="data-table-mini">
            <thead>
                <tr>
                    <th class="row-label" style="width:30px"></th>
                    @foreach($columns as $col)
                    <th>{{ $col }}</th>
                    @endforeach
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="row-label">N</td>
                    @foreach($monthIndices as $m)
                    <td>{{ $row['data_bulanan'][$m]['total_n'] ?? '-' }}</td>
                    @endforeach
                    <td class="row-total">{{ rtrim(rtrim(number_format($row['total_n'], 2, '.', ''), '0'), '.') }}</td>
                </tr>
                <tr>
                    <td class="row-label">D</td>
                    @foreach($monthIndices as $m)
                    <td>{{ ($row['is_absolute'] ?? false) ? '-' : ($row['data_bulanan'][$m]['total_d'] ?? '-') }}</td>
                    @endforeach
                    <td class="row-total">{{ ($row['is_absolute'] ?? false) ? '-' : rtrim(rtrim(number_format($row['total_d'], 2, '.', ''), '0'), '.') }}</td>
                </tr>
                <tr>
                    <td class="row-label">{{ $chartSuffix === '%' ? '%' : 'Hasil' }}</td>
                    @foreach($monthIndices as $m)
                    @php
                        $b        = $row['data_bulanan'][$m] ?? null;
                        $bVal     = $b['capaian_persen'] ?? null;
                        $tVal2    = $row['target_value'] !== null ? (float)$row['target_value'] : null;
                        $isMin2   = str_contains($row['target_label'] ?? '', '≤');
                        $bMissed  = $bVal !== null && $tVal2 !== null && ($isMin2 ? $bVal > $tVal2 : $bVal < $tVal2);
                    @endphp
                    <td @if($bMissed) style="background:#fee2e2;color:#dc2626;font-weight:bold;" @endif>
                        @if($bVal !== null)
                            {{ $b['capaian_label'] ?? rtrim(rtrim(number_format($bVal, 2, ',', ''), '0'), ',').$chartSuffix }}
                        @else
                            <span style="color:#aaa">-</span>
                        @endif
                    </td>
                    @endforeach
                    @php
                        $akkVal   = $row['akumulasi_capaian'];
                        $akkMissed = $akkVal !== null && $tVal2 !== null && ($isMin2 ? $akkVal > $tVal2 : $akkVal < $tVal2);
                    @endphp
                    <td class="row-total" @if($akkMissed) style="background:#fee2e2;color:#dc2626;font-weight:bold;" @endif>
                        @if($akkVal !== null)
                            {{ $row['akumulasi_label'] ?? rtrim(rtrim(number_format($akkVal, 2, ',', ''), '0'), ',').$chartSuffix }}
                        @else -
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="row-label">Target</td>
                    @foreach($monthIndices as $m)
                    <td>{{ $row['target_label'] ?? '-' }}</td>
                    @endforeach
                    <td class="row-total">{{ $row['target_label'] ?? '-' }}</td>
                </tr>
            </tbody>
        </table>

        <div class="nd-legend">N = Numerator (pembilang) &middot; D = Denumerator (penyebut)</div>

        @if(!empty($row['pdsa_quarters']))
            @foreach($row['pdsa_quarters'] as $qData)
            @php
                $pdsa       = $qData['pdsa'];
                $qCapFmt    = $qData['capaian_quarter_label'] ?? rtrim(rtrim(number_format($qData['capaian_quarter'], 2, ',', ''), '0'), ',').$chartSuffix;
                $pdsaFields = [
                    'Plan'   => $pdsa?->plan,
                    'Do'     => $pdsa?->do_description,
                    'Study'  => $pdsa?->study,
                    'Action' => $pdsa?->action_taken,
                ];
            @endphp
            <div class="pdsa-block">
                <div class="pdsa-header">PDSA {{ $row['judul'] }} Triwulan {{ $qData['quarter'] }}</div>
                <table class="pdsa-table">
                    @foreach($pdsaFields as $label => $value)
                    <tr>
                        <td class="pdsa-label">{{ $label }}</td>
                        <td>
                            @if($value)
                                {{ strip_tags($value) }}
                            @else
                                <span class="pdsa-empty">Belum diisi unit</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </table>
            </div>
            @endforeach
        @endif

    </div>
    @endforeach

</div>
{{-- END SECTION 2 --}}


{{-- ===== SECTION 3: BAR CHART + TTD ===== --}}
<div class="section-3">
    <div class="section-header">
        PERBANDINGAN PENCAPAIAN TARGET INDIKATOR {{ strtoupper($unitName ?? '') }} {{ strtoupper($periodeLabel) }}
    </div>

    @php
        $bW = 1000; $bPadL = 200; $bPadR = 65; $bPadT = 36; $bPadB = 32;
        $bBarH = 14; $bBarGap = 5; $bGroupH = $bBarH * 2 + $bBarGap + 18;
        $bCW = $bW - $bPadL - $bPadR;
        $bH  = $bPadT + $bPadB + count($tableData) * $bGroupH;
        // Sumbu bersama harus mengikuti nilai terbesar: indikator hitungan
        // tidak berplafon 100, jadi skala tetap akan memotong batangnya.
        $bSuffixes = array_map(fn($r) => $r['satuan_suffix'] ?? '%', $tableData);
        $bAxisSuffix = count(array_unique($bSuffixes)) === 1 ? reset($bSuffixes) : '';
        $bValues = [];
        foreach ($tableData as $r) {
            if ($r['target_value'] !== null) $bValues[] = (float) $r['target_value'];
            if ($r['akumulasi_capaian'] !== null) $bValues[] = (float) $r['akumulasi_capaian'];
        }
        $bMax = max(1.0, $bValues ? max($bValues) : 1.0);
        $bMax = count(array_unique($bSuffixes)) === 1 && $bAxisSuffix === '%' ? max(100.0, $bMax) : $bMax;
        $bXFn = fn($v) => $v !== null ? round(min((float)$v / $bMax, 1) * $bCW, 2) : 0;
        $bTicks = array_map(fn($f) => round($bMax * $f, 2), [0, 0.25, 0.5, 0.75, 1]);
    @endphp
    <svg xmlns="http://www.w3.org/2000/svg" width="{{ $bW }}" height="{{ $bH }}" class="bar-svg">
        <rect width="{{ $bW }}" height="{{ $bH }}" fill="white"/>
        {{-- Legend --}}
        <rect x="{{ $bPadL }}" y="10" width="12" height="12" fill="#1e3a5f" rx="2"/>
        <text x="{{ $bPadL + 16 }}" y="20" font-size="11" font-family="Times New Roman,serif" fill="#333">Target</text>
        <rect x="{{ $bPadL + 65 }}" y="10" width="12" height="12" fill="#d97706" rx="2"/>
        <text x="{{ $bPadL + 81 }}" y="20" font-size="11" font-family="Times New Roman,serif" fill="#333">Capaian</text>
        {{-- X grid + labels --}}
        @foreach($bTicks as $tick)
            @php $bx = $bPadL + $bXFn($tick); @endphp
            <line x1="{{ $bx }}" y1="{{ $bPadT }}" x2="{{ $bx }}" y2="{{ $bH - $bPadB }}" stroke="#e5e7eb" stroke-width="1"/>
            <text x="{{ $bx }}" y="{{ $bH - $bPadB + 14 }}" font-size="10" font-family="Times New Roman,serif" fill="#888" text-anchor="middle">{{ rtrim(rtrim(number_format($tick, 2, '.', ''), '0'), '.') }}{{ $bAxisSuffix }}</text>
        @endforeach
        {{-- X axis line --}}
        <line x1="{{ $bPadL }}" y1="{{ $bH - $bPadB }}" x2="{{ $bPadL + $bCW }}" y2="{{ $bH - $bPadB }}" stroke="#ccc" stroke-width="1"/>
        {{-- Bars per indicator --}}
        @foreach($tableData as $bi => $brow)
            @php
                $gy = $bPadT + $bi * $bGroupH;
                $tw = $bXFn($brow['target_value']);
                $cw = $bXFn($brow['akumulasi_capaian']);
                $label = mb_strlen($brow['judul']) > 30 ? mb_substr($brow['judul'], 0, 28).'…' : $brow['judul'];
                $capaianFmt = $brow['akumulasi_label'] ?? ($brow['akumulasi_capaian'] !== null
                    ? rtrim(rtrim(number_format($brow['akumulasi_capaian'], 2, '.', ''), '0'), '.').($brow['satuan_suffix'] ?? '%')
                    : '-');
            @endphp
            {{-- Y label --}}
            <text x="{{ $bPadL - 5 }}" y="{{ $gy + $bBarH - 1 }}" font-size="11" font-family="Times New Roman,serif" fill="#333" text-anchor="end">{{ $label }}</text>
            {{-- Target bar --}}
            <rect x="{{ $bPadL }}" y="{{ $gy }}" width="{{ $tw }}" height="{{ $bBarH }}" fill="#1e3a5f" rx="2"/>
            @if($brow['target_value'] !== null)
                <text x="{{ $bPadL + $tw + 4 }}" y="{{ $gy + $bBarH - 2 }}" font-size="10" font-family="Times New Roman,serif" fill="#1e3a5f">{{ rtrim(rtrim(number_format((float) $brow['target_value'], 2, '.', ''), '0'), '.') }}{{ $brow['satuan_suffix'] ?? '%' }}</text>
            @endif
            {{-- Capaian bar --}}
            <rect x="{{ $bPadL }}" y="{{ $gy + $bBarH + $bBarGap }}" width="{{ $cw }}" height="{{ $bBarH }}" fill="#d97706" rx="2"/>
            @if($brow['akumulasi_capaian'] !== null)
            @php
                $bSvgMin    = str_contains($brow['target_label'] ?? '', '≤');
                $bSvgTVal   = $brow['target_value'] !== null ? (float)$brow['target_value'] : null;
                $bSvgMissed = $bSvgTVal !== null && ($bSvgMin ? $brow['akumulasi_capaian'] > $bSvgTVal : $brow['akumulasi_capaian'] < $bSvgTVal);
            @endphp
                <text x="{{ $bPadL + $cw + 4 }}" y="{{ $gy + $bBarH * 2 + $bBarGap - 2 }}" font-size="10" font-family="Times New Roman,serif" fill="{{ $bSvgMissed ? '#dc2626' : '#d97706' }}">{{ $capaianFmt }}</text>
            @endif
        @endforeach
    </svg>

    <table class="data-table-mini" style="margin-bottom: 14px;">
        <thead>
            <tr>
                <th style="width:24px;">No</th>
                <th style="text-align:left;">Indikator</th>
                <th style="width:70px;">Target</th>
                <th style="width:70px;">Capaian</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tableData as $i => $row)
            @php
                $s3Val     = $row['akumulasi_capaian'];
                $s3Fmt     = $row['akumulasi_label'] ?? ($s3Val !== null
                    ? rtrim(rtrim(number_format($s3Val, 2, ',', ''), '0'), ',') . ($row['satuan_suffix'] ?? '%')
                    : '-');
                $s3TVal    = $row['target_value'] !== null ? (float)$row['target_value'] : null;
                $s3Min     = str_contains($row['target_label'] ?? '', '≤');
                $s3Missed  = $s3Val !== null && $s3TVal !== null && ($s3Min ? $s3Val > $s3TVal : $s3Val < $s3TVal);
            @endphp
            <tr>
                <td style="text-align:center;">{{ $i + 1 }}</td>
                <td style="text-align:left;">{{ $row['judul'] }}</td>
                <td style="text-align:center;">{{ $row['target_label'] }}</td>
                <td style="text-align:center; font-weight:bold; {{ $s3Missed ? 'color:#dc2626;' : '' }}">{{ $s3Fmt }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="ttd-wrapper" style="border: 1.5px solid #000; padding: 12px 14px;">
        @include('exports.partials.laporan-unit-ttd')
    </div>
</div>
{{-- END SECTION 3 --}}


{{-- Chart.js removed — charts now rendered as inline SVG --}}

@endif

</body>
</html>
