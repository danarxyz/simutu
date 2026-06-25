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

    .page-break { page-break-before: always; break-before: page; }
    .indicator-profile { page-break-inside: avoid; break-inside: avoid; margin-bottom: 24px; }

    .cover {
        display: flex; flex-direction: column; align-items: center; justify-content: center;
        min-height: 260mm; text-align: center; gap: 24px;
    }
    .cover-logo img { width: 100px; height: 100px; object-fit: contain; }
    .cover-rs-name { font-size: 16px; font-weight: bold; letter-spacing: 0.5px; }
    .cover-tagline { font-size: 11px; color: #666; font-style: italic; }
    .cover-divider { width: 80px; border-top: 2px solid #000; margin: 8px auto; }
    .cover-title { font-size: 20px; font-weight: bold; line-height: 1.5; text-transform: uppercase; }
    .cover-unit { font-size: 15px; font-weight: bold; margin-top: 4px; }
    .cover-year { font-size: 16px; font-weight: bold; border: 2px solid #000; padding: 6px 28px; }
    .cover-generated { font-size: 10px; color: #888; margin-top: 8px; }

    .section-heading {
        font-size: 13px; font-weight: bold; text-align: center;
        text-transform: uppercase; border: 1.5px solid #000;
        padding: 8px; margin-bottom: 14px; letter-spacing: 0.3px;
        background: #f5f5f5;
    }

    .profil-table {
        width: 100%; border-collapse: collapse;
        border: 1.5px solid #000; font-size: 10.5px;
    }
    .profil-table td { border: 1px solid #000; padding: 5px 7px; vertical-align: top; line-height: 1.45; }
    .profil-table .label-col { width: 38%; font-weight: bold; background: #f9f9f9; }
    .profil-table .header-row td { background: #000; color: #fff; font-weight: bold; text-align: center; font-size: 11px; padding: 6px; }
    .rich-content p { margin-bottom: 4px; }
    .rich-content ul, .rich-content ol { padding-left: 16px; }
    .rich-content li { margin-bottom: 2px; }

    .indicator-number { font-size: 11px; font-weight: bold; margin-bottom: 4px; }
</style>
</head>
<body>

@php
    $logoPath = public_path('images/logors.png');
    $logoDataUri = is_file($logoPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
        : null;

    function renderProfilUnit($indicator, $no): string
    {
        $periodeAnalisa = is_array($indicator->periode_analisa_dan_pelaporan)
            ? implode(', ', $indicator->periode_analisa_dan_pelaporan)
            : $indicator->periode_analisa_dan_pelaporan;

        $rows = [
            ['Judul Indikator', e($indicator->judul_indikator)],
            ['Dasar Pemikiran', $indicator->dasar_pemikiran],
            ['Dimensi Mutu', e($indicator->dimensi_mutu)],
            ['Tujuan Peningkatan Mutu', $indicator->tujuan_peningkatan_mutu],
            ['Definisi Operasional', $indicator->definisi_operasional],
            ['Jenis Indikator', e($indicator->jenis_indikator)],
            ['Satuan Pengukur', e($indicator->satuan_pengukur)],
            ['Numerator', $indicator->numerator],
            ['Denominator', $indicator->denominator],
            ['Target Pencapaian', e($indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : '-')],
            ['Formula', e($indicator->formula)],
            ['Metode Pengumpulan Data', e($indicator->metode_pengumpulan_data)],
            ['Sumber Data', e($indicator->sumber_data)],
            ['Periode Pengumpulan Data', e($indicator->periode_pengumpulan_data)],
            ['Periode Analisa dan Pelaporan', e($periodeAnalisa)],
            ['Penanggung Jawab', e($indicator->penanggung_jawab)],
        ];

        $html = '<div class="indicator-profile">';
        $html .= '<div class="indicator-number">'.$no.'. '.e($indicator->judul_indikator).'</div>';
        $html .= '<table class="profil-table">';
        $html .= '<tr class="header-row"><td colspan="2">Profil Indikator</td></tr>';

        foreach ($rows as [$label, $value]) {
            $displayValue = $value ? '<div class="rich-content">'.$value.'</div>' : '-';
            $html .= '<tr><td class="label-col">'.e($label).'</td><td class="value-col">'.$displayValue.'</td></tr>';
        }

        $html .= '</table></div>';

        return $html;
    }
@endphp

{{-- COVER --}}
@if(!empty($manualSections['sampul']?->konten))
<div style="min-height:260mm;">
    @include('exports.partials.kamus-manual-content', ['html' => $manualSections['sampul']->konten])
</div>
@else
<div class="cover">
    @if($logoDataUri)
        <div class="cover-logo"><img src="{{ $logoDataUri }}" alt="Logo RS"></div>
    @endif
    <div>
        <div class="cover-rs-name">RUMAH SAKIT UMUM PRIMA MEDIKA</div>
        <div class="cover-tagline">"care with quality and hospitality"</div>
    </div>
    <div class="cover-divider"></div>
    <div>
        <div class="cover-title">Kamus Profil<br>Indikator Mutu</div>
        <div class="cover-unit">{{ $unit->name }}</div>
    </div>
    <div class="cover-year">TAHUN {{ $book->year }}</div>
    <div class="cover-generated">Digenerate pada: {{ $generatedAt }}</div>
</div>
@endif

{{-- KATA PENGANTAR (manual) --}}
@if(!empty($manualSections['pengantar']?->konten))
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:20px; letter-spacing:0.5px;">
        Kata Pengantar
    </div>
    @include('exports.partials.kamus-manual-content', ['html' => $manualSections['pengantar']->konten])
</div>
@endif

{{-- PERATURAN DIREKTUR (manual) --}}
@if(!empty($manualSections['perdir']?->konten))
<div class="page-break">
    @include('exports.partials.kamus-manual-content', ['html' => $manualSections['perdir']->konten])
</div>
@endif

{{-- DAFTAR ISI --}}
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:20px; letter-spacing:0.5px;">
        Daftar Isi
    </div>
    <table style="width:100%; font-size:11px; border-collapse:collapse;">
        @if($inm->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">A. Indikator Mutu Nasional (INM)</td><td></td></tr>
        @foreach($inm as $i => $ind)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i+1 }}. {{ $ind->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif

        @if($imp_rs->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">B. Indikator Mutu Prioritas RS (IMP-RS)</td><td></td></tr>
        @foreach($imp_rs as $i => $ind)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i+1 }}. {{ $ind->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif

        @if($imp_unit->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">C. Indikator Mutu Prioritas Unit (IMP-Unit)</td><td></td></tr>
        @foreach($imp_unit as $i => $ind)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i+1 }}. {{ $ind->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif

        @if($unit_indicators->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">D. Indikator Mutu Unit {{ $unit->name }}</td><td></td></tr>
        @foreach($unit_indicators as $i => $ind)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i+1 }}. {{ $ind->judul_indikator }}</td><td></td></tr>
        @endforeach
        @endif
    </table>
</div>

{{-- A. INM --}}
@if($inm->isNotEmpty())
<div class="page-break">
    <div class="section-heading">A. Indikator Mutu Nasional (INM)</div>
    @foreach($inm as $i => $indicator)
        {!! renderProfilUnit($indicator, $i + 1) !!}
    @endforeach
</div>
@endif

{{-- B. IMP-RS --}}
@if($imp_rs->isNotEmpty())
<div class="page-break">
    <div class="section-heading">B. Indikator Mutu Prioritas RS (IMP-RS)</div>
    @foreach($imp_rs as $i => $indicator)
        {!! renderProfilUnit($indicator, $i + 1) !!}
    @endforeach
</div>
@endif

{{-- C. IMP-Unit --}}
@if($imp_unit->isNotEmpty())
<div class="page-break">
    <div class="section-heading">C. Indikator Mutu Prioritas Unit (IMP-Unit)</div>
    @foreach($imp_unit as $i => $indicator)
        {!! renderProfilUnit($indicator, $i + 1) !!}
    @endforeach
</div>
@endif

{{-- D. Indikator Mutu Unit --}}
@if($unit_indicators->isNotEmpty())
<div class="page-break">
    <div class="section-heading">D. Indikator Mutu Unit {{ $unit->name }}</div>
    @foreach($unit_indicators as $i => $indicator)
        {!! renderProfilUnit($indicator, $i + 1) !!}
    @endforeach
</div>
@endif

</body>
</html>
