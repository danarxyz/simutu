<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kamus Profil Indikator Mutu RS Prima Medika {{ $book->year }}</title>
<style>
    @page { size: A4 portrait; margin: 15mm 18mm; }

    * { margin: 0; padding: 0; box-sizing: border-box;
        -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 11px; color: #000; }

    /* ===== PAGE BREAKS ===== */
    .page-break { page-break-before: always; break-before: page; }
    .indicator-profile { page-break-inside: avoid; break-inside: avoid; margin-bottom: 24px; }

    /* ===== COVER ===== */
    .cover {
        display: flex; flex-direction: column; align-items: center; justify-content: center;
        min-height: 260mm; text-align: center; gap: 24px;
    }
    .cover-logo img { width: 100px; height: 100px; object-fit: contain; }
    .cover-rs-name { font-size: 16px; font-weight: bold; letter-spacing: 0.5px; }
    .cover-tagline { font-size: 11px; color: #666; font-style: italic; }
    .cover-divider { width: 80px; border-top: 2px solid #000; margin: 8px auto; }
    .cover-title { font-size: 22px; font-weight: bold; line-height: 1.5; text-transform: uppercase; }
    .cover-year {
        font-size: 18px; font-weight: bold;
        border: 2px solid #000; padding: 6px 28px;
    }
    .cover-generated { font-size: 10px; color: #888; margin-top: 8px; }

    /* ===== SECTION HEADING ===== */
    .section-heading {
        font-size: 13px; font-weight: bold; text-align: center;
        text-transform: uppercase; border: 1.5px solid #000;
        padding: 8px; margin-bottom: 14px; letter-spacing: 0.3px;
        background: #f5f5f5;
    }
    .unit-heading {
        font-size: 12px; font-weight: bold;
        border-left: 4px solid #000; padding: 4px 8px;
        margin: 12px 0 8px; background: #fafafa;
    }

    /* ===== PROFIL INDIKATOR TABLE ===== */
    .profil-table {
        width: 100%; border-collapse: collapse;
        border: 1.5px solid #000; font-size: 10.5px;
    }
    .profil-table td {
        border: 1px solid #000; padding: 5px 7px; vertical-align: top; line-height: 1.45;
    }
    .profil-table .label-col {
        width: 38%; font-weight: bold; background: #f9f9f9;
    }
    .profil-table .value-col {
        width: 62%;
    }
    .profil-table .header-row td {
        background: #000; color: #fff; font-weight: bold;
        text-align: center; font-size: 11px; padding: 6px;
    }
    .rich-content p { margin-bottom: 4px; }
    .rich-content ul, .rich-content ol { padding-left: 16px; }
    .rich-content li { margin-bottom: 2px; }

    /* ===== TTD ===== */
    .ttd-section { margin-top: 32px; border: 1.5px solid #000; padding: 16px 18px; }
    .ttd-title { font-size: 12px; font-weight: bold; text-align: center; margin-bottom: 16px; }
    .ttd-row { display: flex; justify-content: center; gap: 0; }
    .ttd-block { flex: 1; text-align: center; padding: 0 12px; font-size: 11px; }
    .ttd-block:not(:last-child) { border-right: 1px solid #ccc; }
    .ttd-role { font-weight: bold; margin-bottom: 4px; }
    .ttd-jabatan { color: #444; margin-bottom: 8px; font-size: 10.5px; }
    .ttd-space { height: 72px; display: flex; align-items: center; justify-content: center; }
    .ttd-space img { max-height: 65px; max-width: 130px; object-fit: contain; mix-blend-mode: multiply; }
    .ttd-name { font-weight: bold; font-size: 11px; border-top: 1px solid #000; padding-top: 5px; margin-top: 5px; }
    .ttd-date { font-size: 10px; color: #444; margin-top: 3px; }

    .indicator-number { font-size: 11px; font-weight: bold; margin-bottom: 4px; }
</style>
</head>
<body>

@php
    $logoPath = public_path('images/logors.png');
    $logoDataUri = is_file($logoPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
        : null;
@endphp

{{-- COVER: gunakan konten manual jika ada, fallback ke cover otomatis --}}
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
    </div>
    <div class="cover-year">TAHUN {{ $book->year }}</div>
    <div class="cover-generated">Digenerate pada: {{ $generatedAt }}</div>
</div>
@endif

@php
    function renderProfil($indicator, $no): string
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
            ['Kriteria Inklusi', $indicator->kriteria_inklusi],
            ['Kriteria Eksklusi', $indicator->kriteria_eksklusi],
            ['Formula', e($indicator->formula)],
            ['Metode Pengumpulan Data', e($indicator->metode_pengumpulan_data)],
            ['Sumber Data', e($indicator->sumber_data)],
            ['Instrumen Pengambilan Data', e($indicator->instrumen_pengambilan_data)],
            ['Besar Sampel', e($indicator->besar_sample)],
            ['Cara Pengambilan Sampel', e($indicator->cara_pengambilan_sample)],
            ['Periode Pengumpulan Data', e($indicator->periode_pengumpulan_data)],
            ['Penyajian Data', e($indicator->penyajian_data)],
            ['Periode Analisa dan Pelaporan Data', e($periodeAnalisa)],
            ['Penanggung Jawab', e($indicator->penanggung_jawab)],
        ];

        $html = '<div class="indicator-profile">';
        $html .= '<div class="indicator-number">'.$no.'. '.$indicator->judul_indikator.'</div>';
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

{{-- LEMBAR PENGESAHAN --}}
<div class="page-break">
    @php $direktur = $signers->get('mengetahui'); @endphp
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:24px; letter-spacing:0.5px;">
        Lembar Pengesahan
    </div>
    <div style="font-size:11px; line-height:1.8; margin-bottom:32px;">
        Kamus Profil Indikator Mutu Tahun {{ $book->year }} Rumah Sakit Umum Prima Medika
        telah disusun dan disahkan sebagai pedoman pengukuran dan pemantauan indikator mutu
        di lingkungan RSU Prima Medika.
    </div>
    <div class="ttd-section" style="margin-top:0;">
        <div class="ttd-title">Disahkan di Denpasar, {{ now()->isoFormat('D MMMM Y') }}</div>
        <div class="ttd-row">
            <div class="ttd-block" style="max-width:280px; margin:0 auto;">
                <div class="ttd-role">Direktur</div>
                <div class="ttd-jabatan">{{ $direktur?->label_jabatan ?? 'Direktur RSU Prima Medika' }}</div>
                <div class="ttd-space">
                    @if(!empty($direktur?->signature_data_uri))
                        <img src="{{ $direktur->signature_data_uri }}" alt="ttd">
                    @endif
                </div>
                <div class="ttd-name">{{ $direktur?->user?->name ?? '________________________________' }}</div>
            </div>
        </div>
    </div>
</div>

{{-- DAFTAR ISI --}}
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:20px; letter-spacing:0.5px;">
        Daftar Isi
    </div>
    <table style="width:100%; font-size:11px; border-collapse:collapse;">
        <tr>
            <td style="padding:3px 0;">Lembar Pengesahan</td>
            <td style="text-align:right; padding:3px 0; white-space:nowrap;">i</td>
        </tr>
        <tr>
            <td style="padding:3px 0;">Daftar Isi</td>
            <td style="text-align:right; padding:3px 0;">ii</td>
        </tr>
        @if($inm->isNotEmpty())
        <tr>
            <td style="padding:6px 0 3px; font-weight:bold;">A. Indikator Mutu Nasional (INM)</td>
            <td></td>
        </tr>
        @foreach($inm as $i => $indicator)
        <tr>
            <td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td>
            <td></td>
        </tr>
        @endforeach
        @endif
        @if($imp_rs->isNotEmpty())
        <tr>
            <td style="padding:6px 0 3px; font-weight:bold;">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</td>
            <td></td>
        </tr>
        @foreach($imp_rs as $i => $indicator)
        <tr>
            <td style="padding:2px 0 2px 16px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td>
            <td></td>
        </tr>
        @endforeach
        @endif
        @if(!empty($imp_unit))
        <tr>
            <td style="padding:6px 0 3px; font-weight:bold;">C. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)</td>
            <td></td>
        </tr>
        @foreach($imp_unit as $unitName => $indicators)
        <tr>
            <td style="padding:3px 0 2px 16px; font-weight:bold;">{{ $unitName }}</td>
            <td></td>
        </tr>
        @foreach($indicators as $i => $indicator)
        <tr>
            <td style="padding:1px 0 1px 32px;">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</td>
            <td></td>
        </tr>
        @endforeach
        @endforeach
        @endif
    </table>
</div>

{{-- SECTION A: INM --}}
@if($inm->isNotEmpty())
<div class="page-break">
    <div class="section-heading">A. Indikator Mutu Nasional (INM)</div>
    @foreach($inm as $i => $indicator)
        {!! renderProfil($indicator, $i + 1) !!}
    @endforeach
</div>
@endif

{{-- SECTION B: IMP-RS --}}
@if($imp_rs->isNotEmpty())
<div class="page-break">
    <div class="section-heading">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</div>
    @foreach($imp_rs as $i => $indicator)
        {!! renderProfil($indicator, $i + 1) !!}
    @endforeach
</div>
@endif

{{-- SECTION C: IMP-Unit --}}
@if(!empty($imp_unit))
<div class="page-break">
    <div class="section-heading">C. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)</div>
    @foreach($imp_unit as $unitName => $indicators)
        <div class="unit-heading">{{ $unitName }}</div>
        @foreach($indicators as $i => $indicator)
            {!! renderProfil($indicator, $i + 1) !!}
        @endforeach
    @endforeach
</div>
@endif

<div style="text-align:right; font-size:9px; color:#aaa; margin-top:16px;">
    Digenerate oleh SIMUTU pada {{ $generatedAt }}
</div>

</body>
</html>
