{{-- Ringkasan: capaian akumulasi dibanding target. Yang tidak tercapai di atas, yang belum ada data diringkas satu baris. --}}
@php
    // Skala batang 0-100%, melebar bila ada capaian atau target persen di atasnya.
    $skala = (float) collect($tableData)
        ->filter(fn ($r) => ($r['satuan_suffix'] ?? '') === '%')
        ->flatMap(fn ($r) => [$r['akumulasi_capaian'] ?? 0, $r['target_value'] ?? 0])
        ->push(100)
        ->max();
    $skala = (int) (ceil($skala / 50) * 50);

    $barRows = collect($tableData)->map(function ($r) use ($skala) {
        $isPct = ($r['satuan_suffix'] ?? '') === '%';
        $cap = $r['akumulasi_capaian'] ?? null;
        $tgt = $r['target_value'] ?? null;
        $gap = $cap !== null && $tgt !== null ? round((float) $cap - (float) $tgt, 1) : null;
        if ($gap !== null && ($r['target_type'] ?? 'maximize') === 'minimize') {
            $gap = -$gap;
        }

        $status = match ($r['akumulasi_status'] ?? null) {
            'Tercapai' => 'tercapai',
            'Tidak Tercapai' => 'tidak',
            default => 'kosong',
        };
        $kata = null;
        if ($gap !== null) {
            $angka = abs($gap);
            $poin = $isPct
                ? number_format($angka, 1, ',', '.').' poin'
                : (fmod($angka, 1.0) === 0.0 ? number_format($angka, 0, ',', '.') : number_format($angka, 1, ',', '.')).' '.trim($r['satuan_suffix'] ?? '');
            $minimize = ($r['target_type'] ?? 'maximize') === 'minimize';
            $kata = match (true) {
                $status === 'tidak' => $minimize ? "{$poin} di atas batas" : "kurang {$poin} dari target",
                $angka < 0.05 => 'tepat target',
                default => $minimize ? "{$poin} di bawah batas" : "lebih {$poin}",
            };
        }

        return $r + [
            'bar_status' => $status,
            'bar_w' => $isPct && $cap !== null ? max(0, min(100, (float) $cap / $skala * 100)) : null,
            'bar_tgt' => $isPct && $tgt !== null ? max(0, min(100, (float) $tgt / $skala * 100)) : null,
            'bar_gap' => $gap,
            'bar_kata' => $kata,
        ];
    });
    $barCount = $barRows->countBy('bar_status');
    $barIsi = $barRows->where('bar_status', '!=', 'kosong')
        ->sortBy(fn ($r) => [$r['bar_status'] === 'tidak' ? 0 : 1, $r['bar_gap'] ?? 0])
        ->values();
    $barKosong = $barRows->where('bar_status', 'kosong')->values();
@endphp
<section x-data class="rounded-2xl border border-gray-200 bg-white px-6 pb-5 pt-5 dark:border-white/10 dark:bg-gray-900" aria-labelledby="capaian-target-judul">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 id="capaian-target-judul" class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Capaian dibanding target</h2>
            <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-400">Batang menunjukkan capaian akumulasi dalam persen, garis tegak menunjukkan target. Yang tidak tercapai ditampilkan paling atas.</p>
        </div>
        <ul class="flex flex-wrap items-center gap-2 text-sm" aria-label="Jumlah indikator per status">
            @foreach([['tercapai', 'Tercapai', 'bg-green-50 text-green-800', 'bg-success-600'], ['tidak', 'Tidak tercapai', 'bg-red-50 text-red-800', 'bg-danger-600'], ['kosong', 'Belum ada data', 'bg-gray-100 text-gray-700', 'bg-gray-400']] as [$key, $label, $chip, $dot])
                <li class="inline-flex h-8 items-center gap-2 rounded-full px-3 font-medium {{ $chip }}">
                    <span class="h-2.5 w-2.5 rounded-full {{ $dot }}" aria-hidden="true"></span>
                    {{ $label }} <span class="font-semibold tabular-nums">{{ $barCount->get($key, 0) }}</span>
                </li>
            @endforeach
            @if($barIsi->isNotEmpty())
                <li class="sm:ml-1 sm:border-l sm:border-gray-300 sm:pl-3 dark:sm:border-white/10">
                    <button type="button"
                            @click="window.simutuUnduhGrafik($root.querySelector('[data-unduh-capaian] svg'), {
                                judul: 'Capaian dibanding target',
                                keterangan: @js('Tercapai '.$barCount->get('tercapai', 0).', tidak tercapai '.$barCount->get('tidak', 0).', belum ada data '.$barCount->get('kosong', 0)),
                                file: 'capaian-dibanding-target',
                            })"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200">
                        @svg('heroicon-m-arrow-down-tray', 'h-4 w-4', ['aria-hidden' => 'true'])
                        Unduh
                    </button>
                </li>
            @endif
        </ul>
    </div>

    @if($barIsi->isNotEmpty())
        <div class="mt-5 hidden grid-cols-[minmax(0,22rem)_minmax(0,1fr)_11rem] gap-5 pb-1 text-xs text-gray-500 md:grid dark:text-gray-400" aria-hidden="true">
            <span>Indikator</span>
            <span class="flex justify-between tabular-nums"><span>0%</span><span>{{ $skala / 2 }}%</span><span>{{ $skala }}%</span></span>
            <span class="text-right">Capaian / target</span>
        </div>
        <ul class="divide-y divide-gray-100 border-t border-gray-100 md:mt-0 dark:divide-white/5 dark:border-white/5" aria-label="Capaian akumulasi dibanding target per indikator">
            @foreach($barIsi as $barRow)
                @php
                    $gap = $barRow['bar_gap'];
                @endphp
                <li class="grid grid-cols-1 items-center gap-1.5 py-2.5 md:grid-cols-[minmax(0,22rem)_minmax(0,1fr)_11rem] md:gap-5">
                    <span class="min-w-0">
                        <span class="line-clamp-2 text-sm leading-5 text-gray-900 dark:text-white" title="{{ $barRow['judul'] }}">{{ $barRow['judul'] }}</span>
                        @if(($barRow['target_type'] ?? 'maximize') === 'minimize')
                            <span class="block text-xs leading-4 text-gray-500 dark:text-gray-400">Makin kecil makin baik</span>
                        @endif
                    </span>
                    @if($barRow['bar_w'] === null || $gap === null)
                        <p class="text-xs text-gray-500 dark:text-gray-400">Satuan bukan persen, lihat angka di kanan.</p>
                    @else
                        <div class="relative h-2.5 rounded-full bg-gray-100 dark:bg-white/10" aria-hidden="true">
                            <div class="absolute inset-y-0 left-0 rounded-full {{ $barRow['bar_status'] === 'tercapai' ? 'bg-success-600' : 'bg-danger-600' }}" style="width: {{ $barRow['bar_w'] }}%"></div>
                            @if($barRow['bar_tgt'] !== null)
                                <div class="absolute bg-gray-900 dark:bg-white" style="left: calc({{ $barRow['bar_tgt'] }}% - 1px); top: -5px; width: 2px; height: 20px"></div>
                            @endif
                        </div>
                    @endif
                    <span class="text-sm tabular-nums md:text-right">
                        <strong class="font-semibold text-gray-900 dark:text-white">{{ $barRow['akumulasi_label'] ?? $barRow['akumulasi_capaian'] }}</strong>
                        <span class="text-gray-500 dark:text-gray-400">/ {{ $barRow['target_label'] ?? '-' }}</span>
                        @if($barRow['bar_kata'] !== null)
                            <span class="block text-xs font-medium {{ $barRow['bar_status'] === 'tidak' ? 'text-danger-700' : 'text-success-700' }}">{{ $barRow['bar_kata'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    @if($barIsi->isNotEmpty())
        @php
            $svgBaris = 44;
            $svgAtas = 28;
            $svgTinggi = $svgAtas + $barIsi->count() * $svgBaris + ($barKosong->isNotEmpty() ? 28 : 0);
            $svgX0 = 470;
            $svgLebarBar = 430;
        @endphp
        <div data-unduh-capaian hidden aria-hidden="true">
            <svg viewBox="0 0 1100 {{ $svgTinggi }}">
                <g font-family="Inter, 'Segoe UI', system-ui, sans-serif" font-size="13" fill="#26231f">
                    <text x="0" y="14" font-size="12" fill="#6b7280">Indikator</text>
                    @foreach([0, 50, 100] as $t)
                        <text x="{{ $svgX0 + $svgLebarBar * $t / 100 }}" y="14" font-size="12" fill="#6b7280" text-anchor="{{ $t === 0 ? 'start' : ($t === 100 ? 'end' : 'middle') }}">{{ $skala * $t / 100 }}%</text>
                    @endforeach
                    <text x="1100" y="14" font-size="12" fill="#6b7280" text-anchor="end">Capaian / target</text>
                    @foreach($barIsi as $i => $barRow)
                        @php
                            $y = $svgAtas + $i * $svgBaris;
                            $warna = $barRow['bar_status'] === 'tercapai' ? '#16a34a' : '#dc2626';
                        @endphp
                        <line x1="0" y1="{{ $y }}" x2="1100" y2="{{ $y }}" stroke="#f3f4f6"/>
                        <text x="0" y="{{ $y + 19 }}">{{ \Illuminate\Support\Str::limit($barRow['judul'], 62) }}</text>
                        @if(($barRow['target_type'] ?? 'maximize') === 'minimize')
                            <text x="0" y="{{ $y + 35 }}" font-size="11" fill="#6b7280">Makin kecil makin baik</text>
                        @endif
                        @if($barRow['bar_w'] === null || $barRow['bar_gap'] === null)
                            <text x="{{ $svgX0 }}" y="{{ $y + 26 }}" font-size="12" fill="#6b7280">Satuan bukan persen, lihat angka di kanan.</text>
                        @else
                            <rect x="{{ $svgX0 }}" y="{{ $y + 17 }}" width="{{ $svgLebarBar }}" height="10" rx="5" fill="#f3f4f6"/>
                            <rect x="{{ $svgX0 }}" y="{{ $y + 17 }}" width="{{ round($svgLebarBar * $barRow['bar_w'] / 100, 1) }}" height="10" rx="5" fill="{{ $warna }}"/>
                            @if($barRow['bar_tgt'] !== null)
                                <rect x="{{ round($svgX0 + $svgLebarBar * $barRow['bar_tgt'] / 100 - 1, 1) }}" y="{{ $y + 12 }}" width="2" height="20" fill="#111827"/>
                            @endif
                        @endif
                        <text x="1100" y="{{ $y + 19 }}" text-anchor="end"><tspan font-weight="600">{{ $barRow['akumulasi_label'] ?? $barRow['akumulasi_capaian'] }}</tspan><tspan fill="#6b7280"> / {{ $barRow['target_label'] ?? '-' }}</tspan></text>
                        @if($barRow['bar_kata'] !== null)
                            <text x="1100" y="{{ $y + 35 }}" text-anchor="end" font-size="11" font-weight="500" fill="{{ $barRow['bar_status'] === 'tidak' ? '#b91c1c' : '#15803d' }}">{{ $barRow['bar_kata'] }}</text>
                        @endif
                    @endforeach
                    @if($barKosong->isNotEmpty())
                        <text x="0" y="{{ $svgTinggi - 6 }}" font-size="12" fill="#6b7280">{{ $barKosong->count() }} indikator belum ada data pada periode ini.</text>
                    @endif
                </g>
            </svg>
        </div>
    @endif

    @if($barKosong->isNotEmpty())
        <details class="group mt-5 rounded-xl bg-gray-50 text-sm leading-6 text-gray-600 dark:bg-white/5 dark:text-gray-400">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-4 py-3 font-semibold text-gray-900 marker:hidden hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-white dark:hover:bg-white/10 [&::-webkit-details-marker]:hidden">
                <span>
                    {{ $barKosong->count() }} indikator belum ada data pada periode ini
                    <span class="ml-1 font-medium text-primary-700 underline underline-offset-2 group-open:hidden dark:text-primary-400">(klik untuk lihat daftar)</span>
                </span>
                @svg('heroicon-m-chevron-down', 'h-5 w-5 shrink-0 text-gray-500 transition-transform group-open:rotate-180', ['aria-hidden' => 'true'])
            </summary>
            <ul class="list-disc space-y-0.5 px-4 pb-3 pl-9">
                @foreach($barKosong as $kosong)
                    <li>{{ $kosong['judul'] }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
