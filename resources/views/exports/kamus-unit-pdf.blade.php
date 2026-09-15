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
    /* Jangan pakai break-inside: avoid di sini: tabel profil (21 baris) sering lebih
       tinggi dari sisa halaman, sehingga seluruh profil terdorong ke halaman berikut
       dan judul bab tertinggal sendirian di halaman kosong. */
    .indicator-profile { margin-bottom: 24px; margin-left: 20px; }

    .section-heading {
        font-size: 13px; font-weight: bold; text-align: left;
        text-transform: uppercase; margin-top: 20px;
        margin-bottom: 14px; letter-spacing: 0.3px;
        page-break-after: avoid; break-after: avoid;
    }

    .indicator-number { font-size: 11px; font-weight: bold; margin-bottom: 4px;
        page-break-after: avoid; break-after: avoid; }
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

@php
    // Huruf bab diberikan berurutan hanya untuk bab yang berisi, supaya daftar isi
    // tidak loncat (A, C, D) ketika unit tidak punya indikator di salah satu layer.
    $sections = collect([
        ['title' => 'Indikator Mutu Nasional (INM)', 'indicators' => $inm, 'categoryKey' => 'nasional'],
        ['title' => 'Indikator Mutu Prioritas Rumah Sakit (IMP-RS)', 'indicators' => $imp_rs, 'categoryKey' => 'prioritas_rs'],
        ['title' => 'Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)', 'indicators' => $imp_unit, 'categoryKey' => 'prioritas_unit'],
        ['title' => 'Indikator Mutu Unit '.$unit->name, 'indicators' => $unit_indicators, 'categoryKey' => 'unit'],
    ])
        ->filter(fn (array $section) => $section['indicators']->isNotEmpty())
        ->values()
        ->map(fn (array $section, int $i) => $section + ['letter' => chr(ord('A') + $i)]);
@endphp

{{-- DAFTAR ISI --}}
<div>
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:20px; letter-spacing:0.5px;">
        Daftar Isi
    </div>
    <table style="width:100%; font-size:11px; border-collapse:collapse;">
        @foreach($sections as $section)
        <tr><td style="padding:6px 0 3px; font-weight:bold;">{{ $section['letter'] }}. {{ $section['title'] }}</td><td></td></tr>
        @foreach($section['indicators'] as $i => $indicator)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endforeach
    </table>
</div>

{{-- BAB INDIKATOR --}}
@foreach($sections as $section)
<div class="page-break">
    <div class="section-heading">{{ $section['letter'] }}. {{ $section['title'] }}</div>
    @foreach($section['indicators'] as $i => $indicator)
        <div class="indicator-profile">
            @include('exports.partials.kamus-indicator-profile', [
                'indicator' => $indicator,
                'number' => $i + 1,
                'categoryKey' => $section['categoryKey'],
            ])
        </div>
    @endforeach
</div>
@endforeach

<div style="text-align:right; font-size:9px; color:#aaa; margin-top:16px;">
    Digenerate oleh SIMUTU pada {{ $generatedAt }}
</div>

</body>
</html>
