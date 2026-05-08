<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Figura Mutu — {{ $unitName }}</title>
<link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@400;700;900&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    @page { size: A4; margin: 0; }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
        font-family: 'Instrument Sans', Arial, sans-serif;
        color: #111;
        background: #fff;
        padding: 8mm;
        height: 297mm;
        overflow: hidden;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .frame {
        border: 8px double #111;
        padding: 8mm;
        height: calc(297mm - 16mm);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        position: relative;
    }

    .bg-layer {
        position: absolute;
        inset: 0;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
        opacity: 0.08;
        pointer-events: none;
        z-index: 0;
    }

    .frame > *:not(.bg-layer) {
        position: relative;
        z-index: 1;
    }

    /* Header */
    .header {
        display: flex;
        align-items: center;
        border-bottom: 3px solid #111;
        padding-bottom: 12px;
        margin-bottom: 12px;
        flex-shrink: 0;
    }
    .logo-circle {
        width: 72px; height: 72px;
        border-radius: 50%;
        border: 2.5px solid #111;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
    }
    .logo-circle span {
        font-family: 'Merriweather', serif;
        font-size: 19px; font-weight: 900;
    }
    .header-center {
        flex: 1; text-align: center; padding: 0 16px;
    }
    .header-center .province {
        font-size: 10px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 5px;
        color: #666; margin-bottom: 4px;
    }
    .header-center .rs-name {
        font-family: 'Merriweather', serif;
        font-size: 26px; font-weight: 900;
        text-transform: uppercase; letter-spacing: 1px;
        line-height: 1.1;
    }
    .header-center .rs-address {
        font-size: 12px; color: #444; margin-top: 4px;
    }
    .header-center .rs-contact {
        font-size: 11px; color: #666; margin-top: 2px;
    }
    .header-spacer { width: 84px; flex-shrink: 0; }

    /* Title */
    .doc-title {
        text-align: center; margin-bottom: 12px; flex-shrink: 0;
    }
    .doc-title h2 {
        font-family: 'Merriweather', serif;
        font-size: 20px; font-weight: 900;
        text-transform: uppercase;
        text-decoration: underline;
        text-underline-offset: 6px;
        text-decoration-thickness: 2px;
    }
    .doc-title .reg-no {
        font-size: 12px; color: #666; margin-top: 6px;
    }

    /* Metadata */
    .meta-block { margin-bottom: 12px; flex-shrink: 0; }
    .meta-block table { width: 100%; font-size: 13px; }
    .meta-block td { padding: 3px 0; vertical-align: middle; }
    .meta-key   { font-weight: 500; width: 140px; color: #444; }
    .meta-sep   { width: 14px; text-align: center; color: #999; }
    .meta-val   { font-weight: 700; font-size: 14px; }
    .meta-key-r { font-weight: 500; text-align: right; width: 80px; color: #444; }
    .meta-val-r { font-weight: 700; font-size: 14px; width: 70px; }

    /* Table */
    table.ind {
        width: 100%;
        border-collapse: collapse;
        border: 2px solid #111;
        font-size: 14px;
        margin-bottom: 14px;
    }
    table.ind thead tr { background: #e8e8e8; }
    table.ind th {
        font-size: 11px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.5px;
        color: #111; padding: 10px 12px;
        text-align: left;
        border-bottom: 2px solid #111;
        border-right: 1px solid #bbb;
    }
    table.ind th:last-child { border-right: none; }
    table.ind th.center { text-align: center; }
    table.ind td {
        padding: 9px 12px; border-bottom: 1px solid #ddd;
        border-right: 1px solid #ddd;
        vertical-align: middle;
    }
    table.ind td:last-child { border-right: none; }
    table.ind tbody tr:last-child td { border-bottom: none; }
    table.ind tbody tr:nth-child(even) { background: #f7f7f7; }

    .col-no  { width: 44px; text-align: center; font-weight: 700; color: #888; }
    .col-kat { width: 100px; text-align: center; font-size: 13px; color: #333; }
    .col-std { width: 108px; text-align: center; }
    .col-judul { font-size: 14px; font-weight: 600; line-height: 1.4; }

    .std-val {
        font-family: 'Merriweather', serif;
        font-size: 17px; font-weight: 900;
    }

    /* Footer */
    .footer {
        margin-top: auto; padding-top: 8px; flex-shrink: 0;
        border-top: 1px solid #bbb;
        display: flex; justify-content: space-between;
        align-items: flex-end;
        font-size: 11px; color: #888;
    }
    .footer-right { text-align: right; }
</style>
</head>
<body>
<div class="frame">

    @if($bgDataUri)
    <div class="bg-layer" style="background-image: url('{{ $bgDataUri }}')"></div>
    @endif

    <div class="header">
        <div class="logo-circle"><span>RS</span></div>
        <div class="header-center">
            <div class="province">Pemerintah Provinsi Bali</div>
            <div class="rs-name">Rumah Sakit Prima Medika</div>
            <div class="rs-address">Jl. Gatot Subroto Barat No.1, Kota Denpasar, Bali 80119</div>
            <div class="rs-contact">Telp: (0361) 123456 &nbsp;|&nbsp; Email: akreditasi@primamedika.co.id</div>
        </div>
        <div class="header-spacer" style="width:72px;flex-shrink:0"></div>
    </div>

    <div class="doc-title">
        <h2>Figura Indikator Mutu</h2>
        <div class="reg-no">Nomor Registrasi: FM-{{ strtoupper(preg_replace('/\s+/', '', $unitName)) }}/{{ $tahun }}/001</div>
    </div>

    <div class="meta-block">
        <table>
            <tr>
                <td class="meta-key">Unit Kerja</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ $unitName }}</td>
                <td class="meta-key-r">Tahun</td>
                <td class="meta-sep">:</td>
                <td class="meta-val-r">{{ $tahun }}</td>
            </tr>
            <tr>
                <td class="meta-key">Total Indikator</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ count($rows) }} Indikator Kinerja</td>
                <td class="meta-key-r">Kategori</td>
                <td class="meta-sep">:</td>
                <td class="meta-val-r" style="font-size:12px">{{ implode(', ', array_unique(array_column($rows, 'kategori'))) }}</td>
            </tr>
        </table>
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
                        <span class="std-val">{!! $row['target_type'] === 'maximize' ? '≥' : '≤' !!}{{ rtrim(rtrim(number_format($row['target'], 2, '.', ''), '0'), '.') }}%</span>
                    @else
                        <span style="color:#ccc">&mdash;</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        <div>&copy; {{ $tahun }} SIMUTU &mdash; Sistem Indikator Mutu RS Prima Medika. Dilarang memperbanyak tanpa izin.</div>
        <div class="footer-right">Dicetak: {{ $generatedAt }}</div>
    </div>

</div>
</body>
</html>
