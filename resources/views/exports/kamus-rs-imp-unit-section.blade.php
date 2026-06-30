<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2cm 2cm 2.5cm 2cm; @bottom-center { content: counter(page, decimal); font-size: 9pt; color: #333; } }
html { counter-reset: page {{ $startPage - 1 }}; }
body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; line-height: 1.5; margin: 0; }
body, table, td, div, p, span, strong { font-family: 'Times New Roman', Times, serif; }
.page-break { page-break-before: always; }
.section-heading { font-size: 11pt; font-weight: bold; text-align: left; text-transform: uppercase; margin-top: 24px; margin-bottom: 14px; letter-spacing: 0.3px; }
.unit-heading { font-size: 11pt; font-weight: bold; border-left: 4px solid #000; padding: 4px 8px; margin-bottom: 12px; background: #fafafa; margin-left: 20px; }
.ind-block { margin-bottom: 24px; }
.unit-ind-block { margin-left: 40px; }
.indicator-number { font-size: 11pt; font-weight: bold; margin: 0 0 6px; padding-left: 0; }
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

@if ($showCategoryHeader ?? false)
<div class="section-heading">C. INDIKATOR MUTU PRIORITAS UNIT PELAYANAN</div>
@endif

<div class="unit-heading">{{ strtoupper($unitName) }}</div>

@foreach ($indicators as $i => $indicator)
@if ($i > 0)<div class="page-break"></div>@endif

<div class="ind-block unit-ind-block">
    @include('exports.partials.kamus-indicator-profile', ['indicator' => $indicator, 'number' => $i + 1, 'categoryKey' => 'prioritas_unit'])
</div>

@endforeach

</body>
</html>
