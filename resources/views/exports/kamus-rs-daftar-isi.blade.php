<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2.5cm; @bottom-center { content: counter(page, lower-roman); font-size: 9pt; color: #333; } }
html { counter-reset: page 1; }
body { font-family: Arial, sans-serif; font-size: 10.5pt; line-height: 1.7; margin: 0; }
h2 { text-align: center; font-size: 14pt; margin: 0 0 20px; text-transform: uppercase; }
.entry { display: flex; align-items: baseline; margin-bottom: 2px; }
.title { flex: 0 0 auto; max-width: 78%; }
.gap { flex: 1; border-bottom: 1px dotted #999; margin: 0 6px 4px; min-width: 8px; }
.pg { flex: 0 0 auto; min-width: 24px; text-align: right; }
.sec { font-weight: bold; margin-top: 14px; }
.indent { padding-left: 18px; }
</style>
</head>
<body>
<h2>Daftar Isi</h2>

<div class="entry"><span class="title">Lembar Pengesahan</span><span class="gap"></span><span class="pg">i</span></div>
<div class="entry"><span class="title">Daftar Isi</span><span class="gap"></span><span class="pg">ii</span></div>
<div class="entry sec"><span class="title">Peraturan Direktur</span><span class="gap"></span><span class="pg"></span></div>

<div class="entry sec" style="margin-top:16px;"><span class="title">A. Indikator Mutu Nasional</span><span class="gap"></span><span class="pg"></span></div>
@foreach ($inmIndicators as $i => $indicator)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ $indicator->judul_indikator }}</span><span class="gap"></span><span class="pg">{{ $inmPageStarts[$i] ?? '' }}</span></div>
@endforeach

<div class="entry sec" style="margin-top:12px;"><span class="title">B. Indikator Mutu Prioritas Rumah Sakit</span><span class="gap"></span><span class="pg"></span></div>
@foreach ($impRsIndicators as $i => $indicator)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ $indicator->judul_indikator }}</span><span class="gap"></span><span class="pg">{{ $impRsPageStarts[$i] ?? '' }}</span></div>
@endforeach

<div class="entry sec" style="margin-top:12px;"><span class="title">C. Indikator Mutu Prioritas Unit Pelayanan</span><span class="gap"></span><span class="pg"></span></div>
@foreach ($impUnitData as $i => $u)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ strtoupper($u['name']) }}</span><span class="gap"></span><span class="pg">{{ $impUnitPageStarts[$i] ?? '' }}</span></div>
@endforeach
</body>
</html>
