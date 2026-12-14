@php
    $trend = $this->trendSeries;
@endphp

@if($trend)
    @php
        $suffix = trim($trend['satuan_suffix'] ?? '');
        $fmt = fn (?float $v): string => $v === null ? '-' : number_format($v, 1, ',', '.').($suffix !== '' ? ($suffix === '%' ? '%' : ' '.$suffix) : '');
        $bulanLabel = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        $triLabel = ['TW1', 'TW2', 'TW3', 'TW4'];

        // Sumbu Y memakai kelipatan rapi (0,5 / 1 / 2 / 5 / 10 ...) supaya label mudah dibaca.
        $build = function (array $labels, array $ini, array $lalu) use ($trend, $fmt, $suffix) {
            $ini = array_values($ini);
            $lalu = array_values($lalu);
            $semua = array_values(array_filter(array_merge($ini, $trend['ada_tahun_lalu'] ? $lalu : [], $trend['target'] !== null ? [$trend['target']] : []), fn ($v) => $v !== null));
            if ($semua === []) {
                return null;
            }
            $mn = min($semua);
            $mx = max($semua);
            $rentang = max($mx - $mn, 1.0);
            $step = 0.5;
            foreach ([0.5, 1, 2, 2.5, 5, 10, 20, 25, 50, 100, 200, 500, 1000] as $s) {
                $step = $s;
                if ($rentang / $s <= 4) {
                    break;
                }
            }
            $lo = floor(($mn - $step * 0.3) / $step) * $step;
            $hi = ceil(($mx + $step * 0.3) / $step) * $step;
            if ($mn >= 0 && $lo < 0) {
                $lo = 0;
            }
            // Sumbu berhenti di 100% kecuali datanya memang di atas itu (rasio keuangan).
            if ($suffix === '%' && $mx <= 100 && $hi > 100) {
                $hi = 100;
            }
            $n = count($labels);
            $kiri = 64;
            $lebar = 996;
            $x = fn (int $i): float => $n > 1 ? $kiri + $lebar * (($i + 0.5) / $n) : $kiri + $lebar / 2;
            $y = fn (float $v): float => 24 + (($hi - $v) / max($hi - $lo, 0.0001)) * 176;
            $jalur = function (array $deret) use ($x, $y): string {
                $d = '';
                $putus = true;
                foreach ($deret as $i => $v) {
                    if ($v === null) {
                        $putus = true;

                        continue;
                    }
                    $d .= ($putus ? 'M' : 'L').round($x($i), 1).' '.round($y($v), 1).' ';
                    $putus = false;
                }

                return trim($d);
            };
            $ticks = [];
            $desimal = $step < 1 ? 1 : 0;
            for ($v = $lo; $v <= $hi + 0.0001; $v += $step) {
                $ticks[] = ['y' => round($y($v), 1), 'label' => number_format($v, $desimal, ',', '.').($suffix === '%' ? '%' : '')];
            }
            $ringkas = [];
            foreach ($labels as $i => $label) {
                $ringkas[] = $label.' '.$fmt($ini[$i] ?? null);
            }

            return compact('labels', 'ini', 'lalu', 'x', 'y', 'jalur', 'ticks', 'ringkas');
        };

        $charts = [
            [
                'id' => 'triwulan',
                'tombol' => 'Triwulan',
                'judul' => 'Tren per triwulan',
                'chart' => $build($triLabel, $trend['triwulan']['ini'], $trend['triwulan']['lalu']),
                'labels' => $triLabel,
            ],
            [
                'id' => 'bulanan',
                'tombol' => 'Bulan',
                'judul' => 'Tahun ini dibanding tahun lalu',
                'chart' => $build($bulanLabel, $trend['bulanan']['ini'], $trend['bulanan']['lalu']),
                'labels' => $bulanLabel,
            ],
        ];

        // Selisih triwulan terakhir yang berisi data dengan triwulan yang sama tahun lalu.
        $selisih = null;
        foreach (array_reverse(array_keys($trend['triwulan']['ini']), true) as $k) {
            $vIni = $trend['triwulan']['ini'][$k] ?? null;
            $vLalu = $trend['triwulan']['lalu'][$k] ?? null;
            if ($vIni !== null) {
                if ($trend['ada_tahun_lalu'] && $vLalu !== null) {
                    $selisih = ['nilai' => $vIni - $vLalu, 'label' => 'TW'.$k.' '.$trend['tahun_lalu']];
                }
                break;
            }
        }
    @endphp

    <section x-data="{ mode: 'triwulan' }" class="rounded-2xl border border-gray-200 bg-white px-6 pb-4 pt-5 dark:border-white/10 dark:bg-gray-900" aria-labelledby="tren-indikator-judul">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="tren-indikator-judul" class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Tren indikator</h2>
                <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-400">Capaian satu indikator dari waktu ke waktu, {{ $trend['tahun'] }} dibanding {{ $trend['tahun_lalu'] }}.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <label for="tren-indikator-pilih" class="sr-only">Indikator</label>
                <select id="tren-indikator-pilih" wire:model.live="trendMappingId"
                        class="min-h-10 max-w-xs rounded-xl border border-gray-300 bg-white px-3 text-sm font-medium text-gray-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white">
                    @foreach($trend['pilihan'] as $id => $judul)
                        <option value="{{ $id }}" @selected($id === $trend['mapping_id'])>{{ $judul }}</option>
                    @endforeach
                </select>
                <div class="flex gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/5" role="group" aria-label="Lihat tren per">
                    @foreach($charts as $c)
                        <button type="button" @click="mode = '{{ $c['id'] }}'" :aria-pressed="(mode === '{{ $c['id'] }}').toString()"
                                :class="mode === '{{ $c['id'] }}' ? 'bg-white font-semibold text-gray-950 dark:bg-gray-800 dark:text-white' : 'font-medium text-gray-600 dark:text-gray-400'"
                                class="h-9 rounded-lg px-4 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500">{{ $c['tombol'] }}</button>
                    @endforeach
                </div>
                <button type="button"
                        @click="window.simutuUnduhGrafik($root.querySelector('[data-tren=' + mode + '] svg'), {
                            judul: @js('Tren indikator: '.($trend['pilihan'][$trend['mapping_id']] ?? '')),
                            keterangan: (mode === 'triwulan' ? 'Per triwulan, ' : 'Per bulan, ') + @js($trend['tahun'].' dibanding '.$trend['tahun_lalu']),
                            legenda: @js(array_values(array_filter([
                                ['label' => (string) $trend['tahun'], 'warna' => '#c23f12'],
                                $trend['ada_tahun_lalu'] ? ['label' => (string) $trend['tahun_lalu'], 'warna' => '#8a8278'] : null,
                                $trend['target'] !== null ? ['label' => 'Target '.$fmt((float) $trend['target']), 'warna' => '#625d56', 'putus' => true] : null,
                            ]))),
                            file: @js('tren-'.($trend['pilihan'][$trend['mapping_id']] ?? 'indikator').'-'.$trend['tahun']) + '-' + mode,
                        })"
                        class="inline-flex h-10 items-center gap-1.5 rounded-xl border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200">
                    @svg('heroicon-m-arrow-down-tray', 'h-4 w-4', ['aria-hidden' => 'true'])
                    Unduh
                </button>
            </div>
        </div>

        @foreach($charts as $c)
            @php $ch = $c['chart']; @endphp
            <div data-tren="{{ $c['id'] }}" x-show="mode === '{{ $c['id'] }}'" @if($c['id'] !== 'triwulan') x-cloak @endif>
                <h3 class="sr-only">{{ $c['judul'] }}</h3>
                @if($ch === null)
                    <p class="py-10 text-center text-sm text-gray-600 dark:text-gray-400">Belum ada data untuk digambar.</p>
                @else
                    <svg viewBox="0 0 1100 244" class="mt-2 block w-full" role="img"
                         aria-label="Grafik garis capaian {{ $c['judul'] }}. {{ $trend['tahun'] }}: {{ implode(', ', $ch['ringkas']) }}.{{ $trend['target'] !== null ? ' Target '.$fmt((float) $trend['target']).'.' : '' }}{{ $trend['ada_tahun_lalu'] ? '' : ' Belum ada data '.$trend['tahun_lalu'].'.' }}">
                        <g font-family="Inter, system-ui, sans-serif" font-size="12" fill="#625d56">
                            @foreach($ch['ticks'] as $t)
                                <line x1="64" y1="{{ $t['y'] }}" x2="1060" y2="{{ $t['y'] }}" stroke="#ddd9d2"/>
                                <text x="52" y="{{ $t['y'] + 4 }}" text-anchor="end">{{ $t['label'] }}</text>
                            @endforeach
                            @if($trend['target'] !== null)
                                <line x1="64" y1="{{ round($ch['y']((float) $trend['target']), 1) }}" x2="1060" y2="{{ round($ch['y']((float) $trend['target']), 1) }}" stroke="#625d56" stroke-width="1.5" stroke-dasharray="6 4"/>
                            @endif
                            @if($trend['ada_tahun_lalu'])
                                <path d="{{ $ch['jalur']($ch['lalu']) }}" fill="none" stroke="#8a8278" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                                @foreach($ch['lalu'] as $i => $v)
                                    @if($v !== null)
                                        <circle cx="{{ round($ch['x']($i), 1) }}" cy="{{ round($ch['y']($v), 1) }}" r="3.5" fill="#8a8278"/>
                                        @if(count($ch['labels']) <= 4)
                                            <text x="{{ round($ch['x']($i), 1) }}" y="{{ round($ch['y']($v), 1) + 20 }}" text-anchor="middle" font-size="11" font-weight="500">{{ $fmt($v) }}</text>
                                        @endif
                                    @endif
                                @endforeach
                            @endif
                            <path d="{{ $ch['jalur']($ch['ini']) }}" fill="none" stroke="#c23f12" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                            @foreach($ch['ini'] as $i => $v)
                                @if($v !== null)
                                    <circle cx="{{ round($ch['x']($i), 1) }}" cy="{{ round($ch['y']($v), 1) }}" r="5" fill="#fff" stroke="#c23f12" stroke-width="2.5"/>
                                    <text x="{{ round($ch['x']($i), 1) }}" y="{{ round($ch['y']($v), 1) - 12 }}" text-anchor="middle" font-weight="600" font-size="{{ count($ch['labels']) <= 4 ? 12 : 11 }}" fill="#26231f">{{ $fmt($v) }}</text>
                                @endif
                            @endforeach
                            @foreach($ch['labels'] as $i => $label)
                                <text x="{{ round($ch['x']($i), 1) }}" y="232" text-anchor="middle">{{ $label }}</text>
                            @endforeach
                        </g>
                    </svg>
                @endif
            </div>
        @endforeach

        <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
            <ul class="flex flex-wrap items-center gap-4 text-sm text-gray-600 dark:text-gray-400">
                <li class="flex items-center gap-1.5"><span class="inline-block w-4 rounded" style="background:#c23f12;height:3px"></span>{{ $trend['tahun'] }}</li>
                @if($trend['ada_tahun_lalu'])
                    <li class="flex items-center gap-1.5"><span class="inline-block w-4 rounded" style="background:#8a8278;height:3px"></span>{{ $trend['tahun_lalu'] }}</li>
                @else
                    <li>Belum ada data {{ $trend['tahun_lalu'] }}</li>
                @endif
                @if($trend['target'] !== null)
                    <li class="flex items-center gap-1.5"><span class="inline-block w-4" style="border-top:2px dashed #625d56"></span>Target {{ $fmt((float) $trend['target']) }}</li>
                @endif
            </ul>
            @if($selisih !== null)
                @php $naik = $selisih['nilai'] >= 0; @endphp
                <span class="inline-flex h-7 items-center rounded-full px-2.5 text-xs font-semibold tabular-nums {{ $naik ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800' }}">
                    {{ ($naik ? '+' : '-').number_format(abs($selisih['nilai']), 1, ',', '.') }} poin dari {{ $selisih['label'] }}
                </span>
            @endif
        </div>
    </section>
@endif
