<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2.5cm; @bottom-center { content: counter(page, lower-roman); font-size: 9pt; color: #333; } }
html { counter-reset: page 1; }
body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; line-height: 1.7; margin: 0; }
h2 { text-align: center; font-size: 14pt; margin: 0 0 20px; text-transform: uppercase; }
/* Entry dengan nomor halaman: judul auto-size, titik-titik isi sisa ruang */
.entry { display: flex; align-items: flex-end; margin-bottom: 3px; }
.title { flex: 0 0 auto; max-width: 82%; word-break: break-word; }
.gap { flex: 1; border-bottom: 1px dotted #999; margin: 0 4px 4px; min-width: 10px; }
.pg { flex: 0 0 auto; min-width: 24px; text-align: right; white-space: nowrap; }
/* Entry tanpa nomor halaman: tidak ada titik-titik, hanya judul */
.entry-nopage { margin-bottom: 3px; }
.entry-nopage .title { word-break: break-word; }
.sec { font-weight: bold; margin-top: 14px; }
.indent { padding-left: 18px; }
</style>
</head>
<body>
<h2>Daftar Isi</h2>

<div class="entry"><span class="title">LEMBAR PENGESAHAN</span><span class="gap"></span><span class="pg">i</span></div>
<div class="entry"><span class="title">DAFTAR ISI</span><span class="gap"></span><span class="pg">ii</span></div>
<div class="entry-nopage sec"><span class="title">PERATURAN DIREKTUR</span></div>

<div class="entry-nopage sec" style="margin-top:16px;"><span class="title">A. INDIKATOR MUTU NASIONAL</span></div>
@foreach ($inmIndicators as $i => $indicator)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ $indicator->judul_indikator }}</span><span class="gap"></span><span class="pg">{{ $inmPageStarts[$i] ?? '' }}</span></div>
@endforeach

<div class="entry-nopage sec" style="margin-top:12px;"><span class="title">B. INDIKATOR MUTU PRIORITAS RUMAH SAKIT</span></div>
@foreach ($impRsIndicators as $i => $indicator)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ $indicator->judul_indikator }}</span><span class="gap"></span><span class="pg">{{ $impRsPageStarts[$i] ?? '' }}</span></div>
@endforeach

<div class="entry-nopage sec" style="margin-top:12px;"><span class="title">C. INDIKATOR MUTU PRIORITAS UNIT PELAYANAN</span></div>
@foreach ($impUnitData as $i => $u)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ strtoupper($u['name']) }}</span><span class="gap"></span><span class="pg">{{ $impUnitPageStarts[$i] ?? '' }}</span></div>
@endforeach
</body>
</html>
