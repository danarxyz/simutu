@php
    $categoryKey = $categoryKey ?? ($indicator->layer ?? 'prioritas_rs');

    $theme = match ($categoryKey) {
        'nasional' => [
            'label_background' => '#fee2e2',
            'header_background' => '#F3900F',
        ],
        'prioritas_unit' => [
            'label_background' => '#dbeafe',
            'header_background' => '#F3900F',
        ],
        default => [
            'label_background' => '#fef3c7',
            'header_background' => '#F3900F',
        ],
    };

    $enumLabels = [
        'jenis_indikator' => ['input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome'],
        'satuan_pengukur' => [
            'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
            'indeks' => 'Indeks', 'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
        ],
        'metode_pengumpulan_data' => [
            'retrospektif' => 'Retrospektif', 'observasi' => 'Observasi', 'survei' => 'Survei',
            'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
        ],
        'periode_pengumpulan_data' => [
            'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
            'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
        ],
        'periode_analisa_dan_pelaporan' => ['harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan'],
        'penyajian_data' => ['tabel' => 'Tabel', 'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart'],
    ];

    $resolveLabel = static function (string $field, ?string $key) use ($enumLabels): string {
        if (blank($key)) {
            return '-';
        }

        return $enumLabels[$field][$key] ?? ucwords(str_replace('_', ' ', $key));
    };

    $resolveMultiLabel = static function (string $field, mixed $value) use ($resolveLabel): string {
        $items = is_array($value)
            ? $value
            : array_map('trim', explode(',', (string) $value));
        $items = array_filter($items);
        if (empty($items)) {
            return '-';
        }

        return implode(', ', array_map(fn ($k) => $resolveLabel($field, $k), $items));
    };

    $capitalizeFirst = static function (?string $value): string {
        $value = trim((string) $value);

        if ($value === '') {
            return '-';
        }

        return mb_strtoupper(mb_substr($value, 0, 1)).mb_substr($value, 1);
    };

    $formatPlainValue = static function (mixed $value, bool $capitalize = true) use ($capitalizeFirst): string {
        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return '-';
        }

        return $capitalize ? $capitalizeFirst($text) : $text;
    };

    $periodeAnalisa = $resolveMultiLabel('periode_analisa_dan_pelaporan', $indicator->periode_analisa_dan_pelaporan ?? []);

    // Formula: visual fraction, italic, no borders
    $multiplierText = match ($indicator->satuan_pengukur ?? '') {
        'persentase' => '&times; 100%',
        'permil'     => '&times; 1.000&permil;',
        default      => null,
    };
    $isCountingUnit = in_array($indicator->satuan_pengukur ?? '', ['jumlah_hari', 'jumlah_kejadian']);

    if ($isCountingUnit) {
        $formulaHtml = '<div style="font-style:italic;">'.e(trim((string) ($indicator->numerator ?? ''))).'</div>';
    } else {
        $nText = e(trim((string) ($indicator->numerator ?? ''))) ?: '-';
        $dText = e(trim((string) ($indicator->denominator ?? ''))) ?: '-';
        $formulaHtml = '<div style="font-style:italic;line-height:1.7;">'
            . '<div style="text-align:center;">'.$nText.'</div>'
            . '<div style="display:flex;align-items:center;margin:3px 0;">'
            . '<div style="flex:1;border-top:1.5px dashed #000;"></div>'
            . ($multiplierText ? '<span style="white-space:nowrap;margin-left:6px;">'.$multiplierText.'</span>' : '')
            . '</div>'
            . '<div style="text-align:center;">'.$dText.'</div>'
            . '</div>';
    }

    // Kriteria: satu baris gabungan
    $inklusiContent = filled(trim(strip_tags((string) ($indicator->kriteria_inklusi ?? ''))))
        ? (string) $indicator->kriteria_inklusi : '-';
    $eksklusiContent = filled(trim(strip_tags((string) ($indicator->kriteria_eksklusi ?? ''))))
        ? (string) $indicator->kriteria_eksklusi : '-';
    $kriteriaHtml = '<strong>Kriteria Inklusi:</strong>'
        . '<div class="rich" style="margin:2px 0 8px;">'.$inklusiContent.'</div>'
        . '<strong>Kriteria Eksklusi:</strong>'
        . '<div class="rich" style="margin:2px 0;">'.$eksklusiContent.'</div>';

    $rows = [
        ['Judul Indikator', $formatPlainValue($indicator->judul_indikator), false],
        ['Dasar Pemikiran', $indicator->dasar_pemikiran, true],
        ['Dimensi Mutu', $formatPlainValue($indicator->dimensi_mutu), false],
        ['Tujuan Peningkatan Mutu', $indicator->tujuan_peningkatan_mutu, true],
        ['Definisi Operasional', $indicator->definisi_operasional, true],
        ['Jenis Indikator', $resolveLabel('jenis_indikator', $indicator->jenis_indikator), false],
        ['Satuan Pengukur', $resolveLabel('satuan_pengukur', $indicator->satuan_pengukur), false],
        ['Numerator', $indicator->numerator, true],
        ['Denumerator', $indicator->denominator, true],
        ['Target Pencapaian', $formatPlainValue($indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : '-', false), false],
        ['Kriteria', $kriteriaHtml, true],
        ['Formula', $formulaHtml, true],
        ['Metode Pengumpulan Data', $resolveLabel('metode_pengumpulan_data', $indicator->metode_pengumpulan_data), false],
        ['Sumber Data', $formatPlainValue($indicator->sumber_data), false],
        ['Instrumen Pengambilan Data', $formatPlainValue($indicator->instrumen_pengambilan_data), false],
        ['Besar Sampel', $formatPlainValue($indicator->besar_sample), false],
        ['Cara Pengambilan Sampel', $formatPlainValue($indicator->cara_pengambilan_sample), false],
        ['Periode Pengumpulan Data', $resolveLabel('periode_pengumpulan_data', $indicator->periode_pengumpulan_data), false],
        ['Penyajian Data', $resolveMultiLabel('penyajian_data', $indicator->penyajian_data ?? ''), false],
        ['Periode Analisa dan Pelaporan Data', $periodeAnalisa, false],
        ['Penanggung Jawab', $formatPlainValue($indicator->penanggung_jawab), false],
    ];
@endphp

{{-- Judul indikator dan baris kepala berada di dalam <thead> supaya keduanya ikut
     terulang di halaman lanjutan ketika tabel profil (21 baris) terpotong. Sebagai
     elemen terpisah di atas tabel, judulnya bisa tertinggal sendirian di halaman
     sebelumnya karena page-break-after: avoid tidak selalu dipatuhi perender PDF. --}}
<table class="profil">
    <thead style="display: table-header-group;">
        <tr class="judul-indikator">
            <td colspan="2" style="border: none; padding: 0 0 4px; font-weight: bold; text-align: left;">{{ $number ?? '' }}. {{ $indicator->judul_indikator }}</td>
        </tr>
        <tr class="hdr">
            <td class="col-standard" style="background: {{ $theme['header_background'] }};">Standar</td>
            <td class="col-description" style="background: {{ $theme['header_background'] }};">Deskripsi</td>
        </tr>
    </thead>
    <tbody>
    @foreach ($rows as [$label, $value, $isRich])
        <tr>
            <td class="lbl" style="background: {{ $theme['label_background'] }};"><strong>{{ $label }}</strong></td>
            <td>
                @if ($isRich)
                    @if (filled(trim(strip_tags((string) $value))))
                        <div class="rich">{!! $value !!}</div>
                    @else
                        -
                    @endif
                @else
                    {{ $value }}
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
