<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Figura Mutu — {{ $unitName }}</title>
<link href="https://fonts.googleapis.com/css2?family=Tinos:ital,wght@0,400;0,700;1,400;1,700&display=swap" rel="stylesheet">
<style>
    @page { size: A4; margin: 0; }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
        font-family: 'Times New Roman', Times, 'Tinos', serif;
        color: #111;
        background: #fff;
        padding: 0;
        width: 210mm;
        height: 297mm;
        overflow: hidden;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .frame {
        padding: 0;
        width: 210mm;
        height: 297mm;
        overflow: hidden;
        position: relative;
    }

    .bg-layer {
        position: absolute;
        inset: 0;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
        pointer-events: none;
        z-index: 0;
    }

    .content-layer {
        position: absolute;
        z-index: 1;
        overflow: hidden;
        transform-origin: top left;
    }

    .content-inner {
        display: flex;
        flex-direction: column;
        height: 100%;
    }

    /* Header */
    .header {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        margin-bottom: 24px;
        flex-shrink: 0;
    }
    .header-logo {
        width: 90px;
        height: 90px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .header-logo img {
        width: 90px;
        height: 90px;
        object-fit: contain;
        display: block;
    }
    .header-text {
        margin-left: 0.5cm;
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
    }
    .header-text .rs-name {
        font-size: 16pt;
        font-weight: bold;
        text-transform: uppercase;
        color: #000;
        line-height: 1.2;
    }
    .header-text .rs-tagline {
        font-size: 12pt;
        font-weight: bold;
        font-style: italic;
        color: #000;
        margin-top: 2px;
        line-height: 1.2;
    }

    /* Title */
    .doc-title {
        text-align: center; margin-bottom: 24px; flex-shrink: 0;
    }
    .doc-title h2 {
        font-size: 22px; font-weight: 900;
        text-transform: uppercase;
        line-height: 1.4;
        text-wrap: balance;
    }

    /* Table */
    table.ind {
        width: 100%;
        border-collapse: collapse;
        border: 2px solid #000;
        font-size: 15px;
        margin-bottom: 14px;
    }
    table.ind thead tr { background: #f2f2f2; }
    table.ind th {
        font-size: 14px; font-weight: bold;
        text-transform: uppercase; letter-spacing: 0.5px;
        color: #000; padding: 12px 14px;
        text-align: left;
        border-bottom: 2px solid #000;
        border-right: 1px solid #999;
    }
    table.ind th:last-child { border-right: none; }
    table.ind th.center { text-align: center; }
    table.ind td {
        padding: 12px 14px; border-bottom: 1px solid #ccc;
        border-right: 1px solid #ccc;
        vertical-align: middle;
    }
    table.ind td:last-child { border-right: none; }
    table.ind tbody tr:last-child td { border-bottom: none; }
    table.ind tbody tr:nth-child(even) { background: #fafafa; }

    .col-no  { width: 50px; text-align: center; font-weight: bold; color: #333; }
    .col-kat { width: 110px; text-align: center; font-size: 15px; font-weight: bold; color: #000; letter-spacing: 0.5px; }
    .col-std { width: 120px; text-align: center; }
    .col-judul { font-size: 16px; font-weight: bold; line-height: 1.5; color: #000; }

    .std-val {
        font-size: 18px; font-weight: 900; color: #000;
    }

</style>
</head>
<body>
@php
    $layout = $contentLayout ?? [
        'x' => 12,
        'y' => 6,
        'width' => 186,
        'height' => 279,
        'scale' => 100,
    ];

    $contentStyle = sprintf(
        'left:%dmm;top:%dmm;width:%dmm;height:%dmm;transform:scale(%0.3f);',
        (int) $layout['x'],
        (int) $layout['y'],
        (int) $layout['width'],
        (int) $layout['height'],
        ((int) $layout['scale']) / 100,
    );
@endphp

<div class="frame">

    @if($bgDataUri)
    <div class="bg-layer" style="background-image: url('{{ $bgDataUri }}')"></div>
    @endif

    <div class="content-layer" style="{{ $contentStyle }}">
        <div class="content-inner">
            <div class="header">
                <div class="header-logo">
                    @include('exports.partials.rs-logo')
                </div>
                <div class="header-text">
                    <div class="rs-name">PRIMA MEDIKA HOSPITAL</div>
                    <div class="rs-tagline">“care with quality and hospitality”</div>
                </div>
            </div>

            <div class="doc-title">
                <h2>Figura Indikator Mutu<br>Unit {{ $unitName }} Tahun {{ $tahun }}</h2>
            </div>

            <table class="ind">
                <thead>
                    <tr>
                        <th class="col-no center">No.</th>
                        <th>Judul Indikator Mutu</th>
                        <th class="col-kat center">Kategori</th>
                        <th class="col-std center">Standar</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $row)
                    <tr>
                        <td class="col-no">{{ $i + 1 }}.</td>
                        <td class="col-judul">{{ $row['judul'] }}</td>
                        <td class="col-kat">{{ $row['kategori'] }}</td>
                        <td class="col-std">
                            @if($row['target'] !== null)
                                <span class="std-val">{{ (\App\Enums\TargetType::tryFrom((string) $row['target_type']) ?? \App\Enums\TargetType::Maximize)->symbolFor((float) $row['target']) }}{{ rtrim(rtrim(number_format($row['target'], 2, '.', ''), '0'), '.') }}%</span>
                            @else
                                <span style="color:#ccc">-</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
