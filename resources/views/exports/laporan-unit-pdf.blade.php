<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Indikator Mutu Unit</title>
<style>
    @page { size: A4 landscape; margin: 8mm 10mm; }

    * { margin: 0; padding: 0; box-sizing: border-box;
        -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: Arial, sans-serif; font-size: 12px; color: #000; }

    /* ===== PAGE BREAKS ===== */
    .section-2, .section-3 { page-break-before: always; break-before: page; }
    .indicator-block { page-break-inside: avoid; break-inside: avoid; }

    /* ===== SECTION 1: FISIO TABLE ===== */
    .page-header { border: 1.5px solid #000; }
    .header-top {
        display: flex; align-items: center;
        padding: 8px 12px; border-bottom: 1.5px solid #000; gap: 12px;
    }
    .header-logo { width: 60px; flex-shrink: 0; }
    .header-logo img { width: 60px; height: auto; }
    .header-title { flex: 1; text-align: center; font-size: 13px; font-weight: bold; line-height: 1.5; }
    .header-form { font-size: 11px; text-align: right; align-self: flex-start; white-space: nowrap; }

    .header-unit-row { display: flex; }
    .header-unit-name {
        flex: 1; padding: 6px 12px; font-size: 16px; font-weight: bold;
        letter-spacing: 0.5px; border-right: 1.5px solid #000;
        display: flex; align-items: center;
    }
    .header-period { padding: 6px 12px; min-width: 160px; }
    .header-period table { border: none; }
    .header-period td { padding: 1px 4px; font-size: 12px; }

    .main-table { width: 100%; border-collapse: collapse; border: 1.5px solid #000; border-top: 0; }
    .main-table th {
        font-weight: bold; font-size: 11px; text-align: center;
        padding: 5px 4px; border: 1px solid #000; vertical-align: middle;
    }
    .main-table td { font-size: 11px; padding: 4px 5px; border: 1px solid #000; vertical-align: middle; }

    .col-no { width: 22px; text-align: center; }
    .col-judul { width: 120px; }
    .col-nd-letter { width: 14px; text-align: center; font-weight: bold; }
    .col-hasil { width: 44px; text-align: center; }
    .col-capaian { width: 58px; text-align: center; font-weight: bold; font-size: 13px; }
    .col-standar { width: 58px; text-align: center; font-weight: bold; }

    /* ===== TTD ===== */
    .ttd-wrapper { border: 1.5px solid #000; border-top: 0; padding: 8px 12px; }
    .ttd-row { display: flex; justify-content: space-between; }
    .ttd-block { flex: 1; text-align: center; padding: 0 8px; font-size: 11px; }
    .ttd-block:not(:last-child) { border-right: 1px solid #ddd; }
    .ttd-role { font-weight: bold; margin-bottom: 2px; }
    .ttd-title { color: #444; margin-bottom: 6px; font-size: 11px; }
    .ttd-space { height: 60px; display: flex; align-items: center; justify-content: center; }
    .ttd-space img { max-height: 55px; max-width: 120px; object-fit: contain; mix-blend-mode: multiply; }
    .ttd-name { font-weight: bold; font-size: 11px; border-top: 1px solid #000; padding-top: 3px; margin-top: 3px; }
    .ttd-date { font-size: 10px; color: #444; margin-top: 2px; }

    /* ===== SECTION HEADERS (Section 2 & 3) ===== */
    .section-header {
        font-size: 14px; font-weight: bold; text-align: center;
        text-transform: uppercase; border-bottom: 1.5px solid #000;
        padding: 6px 0 4px; margin-bottom: 4px; letter-spacing: 0.3px;
    }
    .section-subheader {
        font-size: 12px; text-align: center; color: #444;
        margin-bottom: 10px; padding-bottom: 4px;
    }

    /* ===== SECTION 2: TREND CHARTS ===== */
    .indicator-block {
        border: 1px solid #ccc; padding: 8px; margin-bottom: 10px; border-radius: 2px;
    }
    .ind-title-bar {
        display: flex; justify-content: space-between; align-items: baseline;
        margin-bottom: 6px; padding-bottom: 3px; border-bottom: 1px solid #e0e0e0;
    }
    .ind-no-title { font-size: 12px; font-weight: bold; }
    .ind-standar { font-size: 11px; color: #555; }

    .trend-canvas { display: block; margin-bottom: 6px; }

    .data-table-mini { width: 100%; border-collapse: collapse; font-size: 10px; }
    .data-table-mini th {
        background: #f0f0f0; border: 1px solid #ccc;
        padding: 2px 5px; text-align: center; font-size: 10px;
    }
    .data-table-mini td { border: 1px solid #ddd; padding: 2px 5px; text-align: center; }
    .data-table-mini .row-total { background: #f7f7f7; font-weight: bold; }
    .data-table-mini .row-label { text-align: left; font-weight: bold; background: #fafafa; }

    /* ===== SECTION 3: BAR CHART ===== */
    .svg-chart { display: block; margin-bottom: 6px; }
    .bar-svg { display: block; margin-bottom: 12px; }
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
                {{-- Taruh logo RS di public/images/logo-rs.png untuk mengaktifkan: --}}
                {{-- <img src="{{ public_path('images/logo-rs.png') }}" alt="Logo RS"> --}}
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
                $capaianFmt = $capaian !== null
                    ? rtrim(rtrim(number_format($capaian, 2, ',', ''), '0'), ',') . ' %'
                    : '-';
                $targetVal  = $row['target_value'] !== null ? (float) $row['target_value'] : null;
                $isMinimize = str_contains($row['target_label'] ?? '', '≤');
                $isMissed   = $capaian !== null && $targetVal !== null && (
                    $isMinimize ? $capaian > $targetVal : $capaian < $targetVal
                );
                $fmtNum = fn($v) => $v === null ? '-'
                    : ($v == 0 ? '0' : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
            @endphp
            <tr>
                <td class="col-no" rowspan="2" style="text-align:center; vertical-align:middle">{{ $i + 1 }}</td>
                <td class="col-judul" rowspan="2" style="vertical-align:middle">{{ $row['judul'] }}</td>
                <td class="col-nd-letter"><strong>N</strong></td>
                <td>{{ $row['numerator_desc'] ?? '' }}</td>
                <td class="col-hasil">{{ $fmtNum($displayN) }}</td>
                <td class="col-capaian" rowspan="2" style="vertical-align:middle;{{ $isMissed ? 'color:#dc2626;' : '' }}">{{ $capaianFmt }}</td>
                <td class="col-standar" rowspan="2" style="vertical-align:middle">{{ $row['target_label'] }}</td>
            </tr>
            <tr>
                <td class="col-nd-letter"><strong>D</strong></td>
                <td>{{ $row['denominator_desc'] ?? '' }}</td>
                <td class="col-hasil">{{ $fmtNum($displayD) }}</td>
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
        TREN CAPAIAN INDIKATOR &mdash; {{ strtoupper($periodeLabel) }}
    </div>
    <div class="section-subheader">{{ strtoupper($unitName ?? '') }}</div>

    @foreach($tableData as $i => $row)
    <div class="indicator-block">
        <div class="ind-title-bar">
            <span class="ind-no-title">{{ $i + 1 }}. {{ $row['judul'] }}</span>
            <span class="ind-standar">Standar: {{ $row['target_label'] }}</span>
        </div>

        @php
            $svgW = 1000; $svgH = 145;
            $padL = 36; $padR = 15; $padT = 20; $padB = 26;
            $cW = $svgW - $padL - $padR;
            $cH = $svgH - $padT - $padB;
            $nPts = count($monthIndices);
            $xFn = fn($idx) => $padL + ($nPts > 1 ? ($idx / ($nPts - 1)) * $cW : $cW / 2);
            $yFn = fn($v) => $padT + $cH - (min(max($v, 0), 100) / 100) * $cH;
            $chartPts = [];
            foreach ($monthIndices as $idx => $m) {
                $b = $row['data_bulanan'][$m] ?? null;
                $chartPts[$idx] = ($b && $b['capaian_persen'] !== null) ? (float)$b['capaian_persen'] : null;
            }
            // Build segments (skip nulls)
            $segs = []; $seg = [];
            foreach ($chartPts as $idx => $v) {
                if ($v !== null) { $seg[] = [$xFn($idx), $yFn($v)]; }
                else { if ($seg) { $segs[] = $seg; $seg = []; } }
            }
            if ($seg) $segs[] = $seg;
            $targetV = $row['target_value'];
            $targetPx = $targetV !== null ? $yFn(min((float)$targetV, 100)) : null;
            $yTicks = [0, 25, 50, 75, 100];
        @endphp
        <svg xmlns="http://www.w3.org/2000/svg" width="{{ $svgW }}" height="{{ $svgH }}" class="svg-chart" style="border:1px solid #f0f0f0;">
            <rect width="{{ $svgW }}" height="{{ $svgH }}" fill="white"/>
            {{-- Y grid + labels --}}
            @foreach($yTicks as $tick)
                @php $ty = $yFn($tick); @endphp
                <line x1="{{ $padL }}" y1="{{ $ty }}" x2="{{ $padL + $cW }}" y2="{{ $ty }}" stroke="#f0f0f0" stroke-width="1"/>
                <text x="{{ $padL - 3 }}" y="{{ $ty + 3 }}" font-size="9" font-family="Arial,sans-serif" fill="#999" text-anchor="end">{{ $tick }}%</text>
            @endforeach
            {{-- Axes --}}
            <line x1="{{ $padL }}" y1="{{ $padT }}" x2="{{ $padL }}" y2="{{ $padT + $cH }}" stroke="#ddd" stroke-width="1"/>
            <line x1="{{ $padL }}" y1="{{ $padT + $cH }}" x2="{{ $padL + $cW }}" y2="{{ $padT + $cH }}" stroke="#ddd" stroke-width="1"/>
            {{-- X labels --}}
            @foreach($columns as $ci => $col)
                <text x="{{ $xFn($ci) }}" y="{{ $svgH - $padB + 13 }}" font-size="9" font-family="Arial,sans-serif" fill="#888" text-anchor="middle">{{ $col }}</text>
            @endforeach
            {{-- Target dashed line --}}
            @if($targetPx !== null)
                <line x1="{{ $padL }}" y1="{{ $targetPx }}" x2="{{ $padL + $cW }}" y2="{{ $targetPx }}" stroke="#1e3a5f" stroke-width="1.5" stroke-dasharray="5,4"/>
            @endif
            {{-- Capaian fill --}}
            @foreach($segs as $s)
                @if(count($s) >= 2)
                    @php
                        $firstX = $s[0][0]; $lastX = $s[count($s)-1][0]; $baseY = $padT + $cH;
                        $poly = $firstX.','.$baseY.' '.implode(' ', array_map(fn($p)=>$p[0].','.$p[1], $s)).' '.$lastX.','.$baseY;
                    @endphp
                    <polygon points="{{ $poly }}" fill="rgba(217,119,6,0.10)"/>
                @endif
            @endforeach
            {{-- Capaian line --}}
            @foreach($segs as $s)
                @if(count($s) >= 2)
                    <polyline points="{{ implode(' ', array_map(fn($p)=>$p[0].','.$p[1], $s)) }}" fill="none" stroke="#d97706" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                @endif
            @endforeach
            {{-- Capaian points --}}
            @foreach($segs as $s)
                @foreach($s as $p)
                    <circle cx="{{ $p[0] }}" cy="{{ $p[1] }}" r="3.5" fill="#d97706" stroke="white" stroke-width="1.5"/>
                @endforeach
            @endforeach
            {{-- Legend --}}
            <line x1="{{ $padL + 2 }}" y1="10" x2="{{ $padL + 18 }}" y2="10" stroke="#d97706" stroke-width="2"/>
            <circle cx="{{ $padL + 10 }}" cy="10" r="3" fill="#d97706"/>
            <text x="{{ $padL + 22 }}" y="13" font-size="9" font-family="Arial,sans-serif" fill="#555">Capaian</text>
            @if($targetPx !== null)
                <line x1="{{ $padL + 65 }}" y1="10" x2="{{ $padL + 81 }}" y2="10" stroke="#1e3a5f" stroke-width="1.5" stroke-dasharray="4,3"/>
                <text x="{{ $padL + 85 }}" y="13" font-size="9" font-family="Arial,sans-serif" fill="#555">Target ({{ $row['target_value'] }}%)</text>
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
                    <td>{{ $row['data_bulanan'][$m]['total_d'] ?? '-' }}</td>
                    @endforeach
                    <td class="row-total">{{ rtrim(rtrim(number_format($row['total_d'], 2, '.', ''), '0'), '.') }}</td>
                </tr>
                <tr>
                    <td class="row-label">%</td>
                    @foreach($monthIndices as $m)
                    @php
                        $b        = $row['data_bulanan'][$m] ?? null;
                        $bVal     = $b['capaian_persen'] ?? null;
                        $tVal2    = $row['target_value'] !== null ? (float)$row['target_value'] : null;
                        $isMin2   = str_contains($row['target_label'] ?? '', '≤');
                        $bMissed  = $bVal !== null && $tVal2 !== null && ($isMin2 ? $bVal > $tVal2 : $bVal < $tVal2);
                    @endphp
                    <td @if($bMissed) style="color:#dc2626;font-weight:bold" @endif>
                        @if($bVal !== null)
                            {{ rtrim(rtrim(number_format($bVal, 2, ',', ''), '0'), ',') }}%
                        @else
                            <span style="color:#aaa">-</span>
                        @endif
                    </td>
                    @endforeach
                    @php
                        $akkVal   = $row['akumulasi_capaian'];
                        $akkMissed = $akkVal !== null && $tVal2 !== null && ($isMin2 ? $akkVal > $tVal2 : $akkVal < $tVal2);
                    @endphp
                    <td class="row-total" @if($akkMissed) style="color:#dc2626" @endif>
                        @if($akkVal !== null)
                            {{ rtrim(rtrim(number_format($akkVal, 2, ',', ''), '0'), ',') }}%
                        @else -
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    @endforeach

</div>
{{-- END SECTION 2 --}}


{{-- ===== SECTION 3: BAR CHART + TTD ===== --}}
<div class="section-3">
    <div class="section-header">
        PENCAPAIAN vs TARGET &mdash; {{ strtoupper($periodeLabel) }}
    </div>
    <div class="section-subheader">{{ strtoupper($unitName ?? '') }}</div>

    @php
        $bW = 1000; $bPadL = 200; $bPadR = 65; $bPadT = 32; $bPadB = 28;
        $bBarH = 13; $bBarGap = 3; $bGroupH = $bBarH * 2 + $bBarGap + 14;
        $bCW = $bW - $bPadL - $bPadR;
        $bH  = $bPadT + $bPadB + count($tableData) * $bGroupH;
        $bXFn = fn($v) => $v !== null ? round(min((float)$v / 100, 1) * $bCW, 2) : 0;
        $bTicks = [0, 25, 50, 75, 100];
    @endphp
    <svg xmlns="http://www.w3.org/2000/svg" width="{{ $bW }}" height="{{ $bH }}" class="bar-svg">
        <rect width="{{ $bW }}" height="{{ $bH }}" fill="white"/>
        {{-- Legend --}}
        <rect x="{{ $bPadL }}" y="10" width="12" height="12" fill="#1e3a5f" rx="2"/>
        <text x="{{ $bPadL + 16 }}" y="20" font-size="10" font-family="Arial,sans-serif" fill="#333">Target</text>
        <rect x="{{ $bPadL + 65 }}" y="10" width="12" height="12" fill="#d97706" rx="2"/>
        <text x="{{ $bPadL + 81 }}" y="20" font-size="10" font-family="Arial,sans-serif" fill="#333">Capaian</text>
        {{-- X grid + labels --}}
        @foreach($bTicks as $tick)
            @php $bx = $bPadL + $bXFn($tick); @endphp
            <line x1="{{ $bx }}" y1="{{ $bPadT }}" x2="{{ $bx }}" y2="{{ $bH - $bPadB }}" stroke="#e5e7eb" stroke-width="1"/>
            <text x="{{ $bx }}" y="{{ $bH - $bPadB + 14 }}" font-size="9" font-family="Arial,sans-serif" fill="#888" text-anchor="middle">{{ $tick }}%</text>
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
                $capaianFmt = $brow['akumulasi_capaian'] !== null
                    ? rtrim(rtrim(number_format($brow['akumulasi_capaian'], 2, '.', ''), '0'), '.').'%'
                    : '-';
            @endphp
            {{-- Y label --}}
            <text x="{{ $bPadL - 5 }}" y="{{ $gy + $bBarH - 1 }}" font-size="10" font-family="Arial,sans-serif" fill="#333" text-anchor="end">{{ $label }}</text>
            {{-- Target bar --}}
            <rect x="{{ $bPadL }}" y="{{ $gy }}" width="{{ $tw }}" height="{{ $bBarH }}" fill="#1e3a5f" rx="2"/>
            @if($brow['target_value'] !== null)
                <text x="{{ $bPadL + $tw + 4 }}" y="{{ $gy + $bBarH - 2 }}" font-size="9" font-family="Arial,sans-serif" fill="#1e3a5f">{{ $brow['target_value'] }}%</text>
            @endif
            {{-- Capaian bar --}}
            <rect x="{{ $bPadL }}" y="{{ $gy + $bBarH + $bBarGap }}" width="{{ $cw }}" height="{{ $bBarH }}" fill="#d97706" rx="2"/>
            @if($brow['akumulasi_capaian'] !== null)
            @php
                $bSvgMin    = str_contains($brow['target_label'] ?? '', '≤');
                $bSvgTVal   = $brow['target_value'] !== null ? (float)$brow['target_value'] : null;
                $bSvgMissed = $bSvgTVal !== null && ($bSvgMin ? $brow['akumulasi_capaian'] > $bSvgTVal : $brow['akumulasi_capaian'] < $bSvgTVal);
            @endphp
                <text x="{{ $bPadL + $cw + 4 }}" y="{{ $gy + $bBarH * 2 + $bBarGap - 2 }}" font-size="9" font-family="Arial,sans-serif" fill="{{ $bSvgMissed ? '#dc2626' : '#d97706' }}">{{ $capaianFmt }}</text>
            @endif
        @endforeach
    </svg>

    <table class="data-table-mini" style="margin-bottom: 12px;">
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
                $s3Fmt     = $s3Val !== null
                    ? rtrim(rtrim(number_format($s3Val, 2, ',', ''), '0'), ',') . '%'
                    : '-';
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

    <div class="ttd-wrapper" style="border: 1.5px solid #000; padding: 8px 12px;">
        @include('exports.partials.laporan-unit-ttd')
    </div>
</div>
{{-- END SECTION 3 --}}


{{-- Chart.js removed — charts now rendered as inline SVG --}}

@endif

</body>
</html>
