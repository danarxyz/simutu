<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2cm 2cm 2.5cm 2cm; @bottom-center { content: counter(page, decimal); font-size: 9pt; color: #333; } }
html { counter-reset: page {{ $startPage - 1 }}; }
body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; line-height: 1.5; margin: 0; }
.page-break { page-break-before: always; }
table { width: 100%; border-collapse: collapse; margin-top: 8px; }
td { border: 1px solid #333; padding: 5px 8px; vertical-align: top; }
.label { background: #f5f5f5; font-weight: bold; width: 42%; }
h3 { font-size: 12pt; margin: 0 0 12px; border-bottom: 2px solid #333; padding-bottom: 4px; }
h4 { font-size: 11pt; margin: 0 0 8px; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
</style>
</head>
<body>
<h3>{{ strtoupper($unitName) }}</h3>
@foreach ($indicators as $i => $indicator)
    @if ($i > 0)<div class="page-break"></div>@endif
    <h4>{{ $i + 1 }}. {{ $indicator->judul_indikator }}</h4>
    <table>
        <tr><td class="label">Judul Indikator</td><td>{{ $indicator->judul_indikator }}</td></tr>
        <tr><td class="label">Dimensi Mutu</td><td>{{ $indicator->dimensi_mutu }}</td></tr>
        <tr><td class="label">Definisi Operasional</td><td>{!! $indicator->definisi_operasional !!}</td></tr>
        <tr><td class="label">Numerator</td><td>{!! $indicator->numerator !!}</td></tr>
        <tr><td class="label">Denominator</td><td>{!! $indicator->denominator !!}</td></tr>
        <tr><td class="label">Target Capaian</td><td>{{ $indicator->target_pencapaian }}</td></tr>
        <tr><td class="label">Sumber Data</td><td>{{ $indicator->sumber_data }}</td></tr>
        <tr><td class="label">Penanggung Jawab</td><td>{{ $indicator->penanggung_jawab }}</td></tr>
    </table>
@endforeach
</body>
</html>
