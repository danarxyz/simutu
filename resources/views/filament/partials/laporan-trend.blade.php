@php
    $trend = $this->trendSeries;
@endphp

@if($trend)
    @php
        $suffix = trim($trend['satuan_suffix'] ?? '');
        $fmt = fn (?float $v): string => $v === null ? '-' : number_format($v, 1, ',', '.').($suffix !== '' ? ($suffix === '%' ? '%' : ' '.$suffix) : '');
        $bulanLabel = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        $triLabel = ['TW1', 'TW2', 'TW3', 'TW4'];

        // Deret [1..n] -> daftar nilai berurutan; rentang sumbu Y dihitung dari semua nilai dan target.
        $build = function (array $labels, array $ini, array $lalu) use ($trend, $fmt) {
            $ini = array_values($ini);
            $lalu = array_values($lalu);
            $semua = array_values(array_filter(array_merge($ini, $trend['ada_tahun_lalu'] ? $lalu : [], $trend['target'] !== null ? [$trend['target']] : []), fn ($v) => $v !== null));
            if ($semua === []) {
                return null;
            }
            $mn = min($semua);
            $mx = max($semua);
            $rentang = max($mx - $mn, 1.0);
            $lo = $mn - $rentang * 0.15;
            $hi = $mx + $rentang * 0.15;
            $n = count($labels);
            $x = fn (int $i): float => 56 + ($n > 1 ? 480 * $i / ($n - 1) : 240);
            $y = fn (float $v): float => 20 + (($hi - $v) / ($hi - $lo)) * 166;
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
            foreach ([0, 1, 2] as $t) {
                $v = $hi - ($hi - $lo) * ($t / 2);
                $ticks[] = ['y' => round($y($v), 1), 'label' => number_format($v, 0, ',', '.')];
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
                'judul' => 'Tren per triwulan',
                'ket' => 'Capaian tiap triwulan, '.$trend['tahun'].' dibanding '.$trend['tahun_lalu'].'.',
                'chart' => $build($triLabel, $trend['triwulan']['ini'], $trend['triwulan']['lalu']),
                'labels' => $triLabel,
            ],
            [
                'id' => 'bulanan',
                'judul' => 'Tahun ini dibanding tahun lalu',
                'ket' => 'Capaian bulanan '.$trend['tahun'].' dan '.$trend['tahun_lalu'].'.',
                'chart' => $build($bulanLabel, $trend['bulanan']['ini'], $trend['bulanan']['lalu']),
                'labels' => $bulanLabel,
            ],
        ];
    @endphp

    <section class="space-y-4" aria-labelledby="tren-indikator-judul">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="tren-indikator-judul" class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Tren indikator</h2>
            <div class="flex items-center gap-2">
                <label for="tren-indikator-pilih" class="text-sm text-gray-600 dark:text-gray-400">Indikator</label>
                <select id="tren-indikator-pilih" wire:model.live="trendMappingId"
                        class="min-h-10 max-w-xs rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white">
                    @foreach($trend['pilihan'] as $id => $judul)
                        <option value="{{ $id }}" @selected($id === $trend['mapping_id'])>{{ $judul }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach($charts as $c)
                @php $ch = $c['chart']; @endphp
                <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900">
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ $c['judul'] }}</h3>
                    <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-400">{{ $c['ket'] }}</p>

                    @if($ch === null)
                        <p class="mt-6 text-sm text-gray-600 dark:text-gray-400">Belum ada data untuk digambar.</p>
                    @else
                        <svg viewBox="0 0 560 236" class="mt-2 block w-full" role="img"
                             aria-label="Grafik garis capaian {{ $c['judul'] }}. {{ $trend['tahun'] }}: {{ implode(', ', $ch['ringkas']) }}.{{ $trend['target'] !== null ? ' Target '.$fmt((float) $trend['target']).'.' : '' }}{{ $trend['ada_tahun_lalu'] ? '' : ' Belum ada data '.$trend['tahun_lalu'].'.' }}">
                            <g font-family="Inter, system-ui, sans-serif" font-size="12" fill="#625d56">
                                @foreach($ch['ticks'] as $t)
                                    <line x1="56" y1="{{ $t['y'] }}" x2="536" y2="{{ $t['y'] }}" stroke="#ddd9d2"/>
                                    <text x="44" y="{{ $t['y'] + 4 }}" text-anchor="end">{{ $t['label'] }}</text>
                                @endforeach
                                @if($trend['target'] !== null)
                                    <line x1="56" y1="{{ round($ch['y']((float) $trend['target']), 1) }}" x2="536" y2="{{ round($ch['y']((float) $trend['target']), 1) }}" stroke="#625d56" stroke-width="1.5" stroke-dasharray="6 4"/>
                                @endif
                                @if($trend['ada_tahun_lalu'])
                                    <path d="{{ $ch['jalur']($ch['lalu']) }}" fill="none" stroke="#8a8278" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                                @endif
                                <path d="{{ $ch['jalur']($ch['ini']) }}" fill="none" stroke="#c23f12" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                                @foreach($ch['ini'] as $i => $v)
                                    @if($v !== null)
                                        <circle cx="{{ round($ch['x']($i), 1) }}" cy="{{ round($ch['y']($v), 1) }}" r="4" fill="#fff" stroke="#c23f12" stroke-width="2"/>
                                        @if(count($ch['labels']) <= 4)
                                            <text x="{{ round($ch['x']($i), 1) }}" y="{{ round($ch['y']($v), 1) - 11 }}" text-anchor="middle" font-weight="600" font-size="11" fill="#26231f">{{ $fmt($v) }}</text>
                                        @endif
                                    @endif
                                @endforeach
                                @foreach($ch['labels'] as $i => $label)
                                    <text x="{{ round($ch['x']($i), 1) }}" y="210" text-anchor="middle">{{ $label }}</text>
                                @endforeach
                            </g>
                        </svg>
                        <ul class="mt-1 flex flex-wrap items-center gap-4 text-sm text-gray-600 dark:text-gray-400">
                            <li class="flex items-center gap-1.5"><span class="inline-block h-0.5 w-4 rounded" style="background:#c23f12;height:3px"></span>{{ $trend['tahun'] }}</li>
                            @if($trend['ada_tahun_lalu'])
                                <li class="flex items-center gap-1.5"><span class="inline-block w-4 rounded" style="background:#8a8278;height:3px"></span>{{ $trend['tahun_lalu'] }}</li>
                            @else
                                <li>Belum ada data {{ $trend['tahun_lalu'] }}</li>
                            @endif
                            @if($trend['target'] !== null)
                                <li class="flex items-center gap-1.5"><span class="inline-block w-4" style="border-top:2px dashed #625d56"></span>Target {{ $fmt((float) $trend['target']) }}</li>
                            @endif
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@endif
