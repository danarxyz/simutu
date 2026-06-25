<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2cm 2cm 2.5cm 2cm; @bottom-center { content: counter(page, decimal); font-size: 9pt; color: #333; } }
html { counter-reset: page {{ $startPage - 1 }}; }
body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; line-height: 1.5; margin: 0; }
.lampiran { font-size: 10.5pt; margin-bottom: 20px; }
.lampiran table { width: auto; border-collapse: collapse; }
.lampiran td { border: none; padding: 1px 0; vertical-align: top; }
.lampiran .key { width: 120px; }
.lampiran .sep { width: 16px; text-align: center; }
.section-heading { font-size: 11pt; font-weight: bold; text-align: center; text-transform: uppercase; border: 1.5px solid #000; padding: 6px 8px; margin-bottom: 14px; background: #f5f5f5; letter-spacing: 0.3px; }
.indicator-number { font-size: 11pt; font-weight: bold; margin: 0 0 6px; }
table.profil { width: 100%; border-collapse: collapse; border: 1.5px solid #000; }
table.profil td { border: 1px solid #000; padding: 5px 7px; vertical-align: top; line-height: 1.45; }
table.profil .lbl { width: 38%; font-weight: bold; background: #f9f9f9; }
table.profil .hdr td { background: #000; color: #fff; font-weight: bold; text-align: center; font-size: 11pt; padding: 6px; }
.rich p { margin-bottom: 4px; }
.rich ul, .rich ol { padding-left: 16px; }
.rich li { margin-bottom: 2px; }
</style>
</head>
<body>

@php
$periodeAnalisa = is_array($indicator->periode_analisa_dan_pelaporan)
    ? implode(', ', $indicator->periode_analisa_dan_pelaporan)
    : ($indicator->periode_analisa_dan_pelaporan ?? '');

$rows = [
    ['Judul Indikator',                    e($indicator->judul_indikator),                false],
    ['Dasar Pemikiran',                    $indicator->dasar_pemikiran,                   true],
    ['Dimensi Mutu',                       e($indicator->dimensi_mutu),                   false],
    ['Tujuan Peningkatan Mutu',            $indicator->tujuan_peningkatan_mutu,           true],
    ['Definisi Operasional',               $indicator->definisi_operasional,              true],
    ['Jenis Indikator',                    e($indicator->jenis_indikator),                false],
    ['Satuan Pengukur',                    e($indicator->satuan_pengukur),                false],
    ['Numerator',                          $indicator->numerator,                         true],
    ['Denominator',                        $indicator->denominator,                       true],
    ['Target Pencapaian',                  e($indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : '-'), false],
    ['Kriteria Inklusi',                   $indicator->kriteria_inklusi,                  true],
    ['Kriteria Eksklusi',                  $indicator->kriteria_eksklusi,                 true],
    ['Formula',                            e($indicator->formula),                        false],
    ['Metode Pengumpulan Data',            e($indicator->metode_pengumpulan_data),        false],
    ['Sumber Data',                        e($indicator->sumber_data),                    false],
    ['Instrumen Pengambilan Data',         e($indicator->instrumen_pengambilan_data),     false],
    ['Besar Sampel',                       e($indicator->besar_sample),                   false],
    ['Cara Pengambilan Sampel',            e($indicator->cara_pengambilan_sample),        false],
    ['Periode Pengumpulan Data',           e($indicator->periode_pengumpulan_data),       false],
    ['Penyajian Data',                     e($indicator->penyajian_data),                 false],
    ['Periode Analisa dan Pelaporan Data', e($periodeAnalisa),                            false],
    ['Penanggung Jawab',                   e($indicator->penanggung_jawab),               false],
];
@endphp

@if ($showLampiranHeader ?? false)
<div class="lampiran">
    <table>
        <tr><td colspan="3"><strong>Lampiran Peraturan Direktur Rumah Sakit Umum Prima Medika</strong></td></tr>
        <tr><td class="key">Tanggal</td><td class="sep">:</td><td></td></tr>
        <tr><td class="key">Nomor</td><td class="sep">:</td><td></td></tr>
        <tr><td class="key">Tentang</td><td class="sep">:</td><td></td></tr>
    </table>
</div>
@endif

@if (($isFirstInCategory ?? false) && ($categoryLabel ?? ''))
<div class="section-heading">{{ $categoryLabel }}</div>
@endif

<div class="indicator-number">{{ $number ?? '' }}. {{ $indicator->judul_indikator }}</div>

<table class="profil">
    <tr class="hdr"><td colspan="2">Profil Indikator</td></tr>
    @foreach ($rows as [$label, $value, $isRich])
    <tr>
        <td class="lbl">{{ $label }}</td>
        <td>
            @if ($value)
                @if ($isRich)
                    <div class="rich">{!! $value !!}</div>
                @else
                    {{ $value }}
                @endif
            @else
                -
            @endif
        </td>
    </tr>
    @endforeach
</table>

</body>
</html>
