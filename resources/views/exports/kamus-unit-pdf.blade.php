<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kamus Profil Indikator Mutu {{ $unit->name }} {{ $book->year }}</title>
<style>
    @page { size: A4 portrait; margin: 15mm 18mm; }

    * { margin: 0; padding: 0; box-sizing: border-box;
        -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 11px; color: #000; }
    body, table, td, div, p, span, strong { font-family: 'Times New Roman', Times, serif; }

    .page-break { page-break-before: always; break-before: page; }
    .indicator-profile {
        page-break-inside: avoid; break-inside: avoid;
        margin-bottom: 24px; margin-left: 20px;
    }

    .section-heading {
        font-size: 13px; font-weight: bold; text-align: left;
        text-transform: uppercase; margin-top: 20px;
        margin-bottom: 14px; letter-spacing: 0.3px;
    }

    .indicator-number { font-size: 11px; font-weight: bold; margin-bottom: 4px; }
    table.profil { width: 100%; border-collapse: collapse; border: 1.5px solid #000; font-size: 10.5px; }
    table.profil td { border: 1px solid #000; padding: 5px 7px; vertical-align: top; line-height: 1.45; }
    table.profil .lbl { width: 38%; font-weight: 700 !important; }
    table.profil .lbl strong { font-weight: 700 !important; }
    table.profil .hdr td { color: #fff; font-weight: 700; text-align: center; font-size: 11px; padding: 6px; }
    table.profil .col-standard { width: 38%; }
    table.profil .col-description { width: 62%; }
    .rich p { margin: 0 0 4px; }
    .rich ul, .rich ol { padding-left: 16px; margin: 0; }
    .rich li { margin-bottom: 2px; }
</style>
</head>
<body>

{{-- DAFTAR ISI --}}
<div>
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:20px; letter-spacing:0.5px;">
        Daftar Isi
    </div>
    <table style="width:100%; font-size:11px; border-collapse:collapse;">
        @if($inm->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">A. Indikator Mutu Nasional (INM)</td><td></td></tr>
        @foreach($inm as $i => $indicator)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif

        @if($imp_rs->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</td><td></td></tr>
        @foreach($imp_rs as $i => $indicator)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif

        @if($imp_unit->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">C. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)</td><td></td></tr>
        @foreach($imp_unit as $i => $indicator)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif

        @if($unit_indicators->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">D. Indikator Mutu Unit {{ $unit->name }}</td><td></td></tr>
        @foreach($unit_indicators as $i => $indicator)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif
    </table>
</div>

{{-- SECTION A: INM --}}
@if($inm->isNotEmpty())
<div class="page-break">
    <div class="section-heading">A. Indikator Mutu Nasional (INM)</div>
    @foreach($inm as $i => $indicator)
        <div class="indicator-profile">
            @include('exports.partials.kamus-indicator-profile', [
                'indicator' => $indicator,
                'number' => $i + 1,
                'categoryKey' => 'nasional',
            ])
        </div>
    @endforeach
</div>
@endif

{{-- SECTION B: IMP-RS --}}
@if($imp_rs->isNotEmpty())
<div class="page-break">
    <div class="section-heading">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</div>
    @foreach($imp_rs as $i => $indicator)
        <div class="indicator-profile">
            @include('exports.partials.kamus-indicator-profile', [
                'indicator' => $indicator,
                'number' => $i + 1,
                'categoryKey' => 'prioritas_rs',
            ])
        </div>
    @endforeach
</div>
@endif

{{-- SECTION C: IMP-Unit --}}
@if($imp_unit->isNotEmpty())
<div class="page-break">
    <div class="section-heading">C. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)</div>
    @foreach($imp_unit as $i => $indicator)
        <div class="indicator-profile">
            @include('exports.partials.kamus-indicator-profile', [
                'indicator' => $indicator,
                'number' => $i + 1,
                'categoryKey' => 'prioritas_unit',
            ])
        </div>
    @endforeach
</div>
@endif

{{-- SECTION D: Indikator Mutu Unit --}}
@if($unit_indicators->isNotEmpty())
<div class="page-break">
    <div class="section-heading">D. Indikator Mutu Unit {{ $unit->name }}</div>
    @foreach($unit_indicators as $i => $indicator)
        <div class="indicator-profile">
            @include('exports.partials.kamus-indicator-profile', [
                'indicator' => $indicator,
                'number' => $i + 1,
                'categoryKey' => 'unit',
            ])
        </div>
    @endforeach
</div>
@endif

<div style="text-align:right; font-size:9px; color:#aaa; margin-top:16px;">
    Digenerate oleh SIMUTU pada {{ $generatedAt }}
</div>

</body>
</html>
