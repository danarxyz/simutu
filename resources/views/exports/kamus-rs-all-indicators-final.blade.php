<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2cm 2cm 2.5cm 2cm; @bottom-center { content: counter(page, decimal); font-size: 9pt; color: #333; } }
html { counter-reset: page {{ $startPage - 1 }}; }
body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; line-height: 1.5; margin: 0; }
body, table, td, div, p, span, strong { font-family: 'Times New Roman', Times, serif; }
.lampiran { font-size: 10.5pt; margin-bottom: 20px; }
.lampiran table { width: auto; border-collapse: collapse; }
.lampiran td { border: none; padding: 1px 0; vertical-align: top; }
.lampiran .key { width: 120px; }
.lampiran .sep { width: 16px; text-align: center; }
.section-heading { font-size: 11pt; font-weight: bold; text-align: left; text-transform: uppercase; margin-top: 24px; margin-bottom: 14px; letter-spacing: 0.3px; }
.unit-title { font-weight: bold; font-size: 11pt; margin: 20px 0 8px; margin-left: 24px; text-transform: uppercase; }
.ind-block { margin-bottom: 24px; margin-left: 24px; }
.unit-ind-block { margin-left: 48px; }
.indicator-number { font-size: 11pt; font-weight: bold; margin: 0 0 6px; padding-left: 0; }
.unit-ind-block .indicator-number { padding-left: 0; }
table.profil { width: 100%; border-collapse: collapse; border: 1.5px solid #000; }
table.profil td { border: 1px solid #000; padding: 5px 7px; vertical-align: top; line-height: 1.45; }
table.profil .lbl { width: 38%; font-weight: 700 !important; }
table.profil .lbl strong { font-weight: 700 !important; }
table.profil .hdr td { color: #fff; font-weight: 700; text-align: center; font-size: 11pt; padding: 6px; }
table.profil .col-standard { width: 38%; }
table.profil .col-description { width: 62%; }
.rich p { margin: 0 0 4px; }
.rich ul, .rich ol { padding-left: 16px; margin: 0; }
.rich li { margin-bottom: 2px; }
</style>
</head>
<body>

<div class="lampiran">
    <table>
        <tr><td colspan="3"><strong>Lampiran Peraturan Direktur Rumah Sakit Umum Prima Medika</strong></td></tr>
        <tr><td class="key">Tanggal</td><td class="sep">:</td><td>{{ $peraturanTanggal?->translatedFormat('d F Y') ?? '-' }}</td></tr>
        <tr><td class="key">Nomor</td><td class="sep">:</td><td>{{ $peraturanNomor ?: '-' }}</td></tr>
        <tr><td class="key">Tentang</td><td class="sep">:</td><td>{{ $peraturanTentang ?: '-' }}</td></tr>
    </table>
</div>

@if ($inm->isNotEmpty())
<div class="section-heading">A. INDIKATOR MUTU NASIONAL</div>
@foreach ($inm as $i => $indicator)
<div class="ind-block">
    @include('exports.partials.kamus-indicator-profile', [
        'indicator'   => $indicator,
        'number'      => $i + 1,
        'categoryKey' => 'nasional',
    ])
</div>
@endforeach
@endif

@if ($impRs->isNotEmpty())
<div class="section-heading">B. INDIKATOR MUTU PRIORITAS RUMAH SAKIT</div>
@foreach ($impRs as $i => $indicator)
<div class="ind-block">
    @include('exports.partials.kamus-indicator-profile', [
        'indicator' => $indicator,
        'number'    => $i + 1,
    ])
</div>
@endforeach
@endif

@if (!empty($impUnit))
<div class="section-heading">C. INDIKATOR MUTU PRIORITAS UNIT PELAYANAN</div>
@foreach ($impUnit as $unitName => $unitIndicators)
<div class="unit-title">{{ $loop->index + 1 }}. {{ strtoupper($unitName) }}</div>
@foreach ($unitIndicators as $ii => $indicator)
<div class="ind-block unit-ind-block">
    @include('exports.partials.kamus-indicator-profile', [
        'indicator'   => $indicator,
        'number'      => chr(ord('a') + $ii),
        'categoryKey' => 'prioritas_unit',
    ])
</div>
@endforeach
@endforeach
@endif

</body>
</html>
