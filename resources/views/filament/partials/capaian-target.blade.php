{{-- Ringkasan: capaian akumulasi dibanding target. Yang tidak tercapai di atas, yang belum ada data diringkas satu baris. --}}
@php
    $barRows = collect($tableData)->map(function ($r) {
        $isPct = ($r['satuan_suffix'] ?? '') === '%';
        $cap = $r['akumulasi_capaian'] ?? null;
        $tgt = $r['target_value'] ?? null;
        $gap = $cap !== null && $tgt !== null ? round((float) $cap - (float) $tgt, 1) : null;
        if ($gap !== null && ($r['target_type'] ?? 'maximize') === 'minimize') {
            $gap = -$gap;
        }

        return $r + [
            'bar_status' => match ($r['akumulasi_status'] ?? null) {
                'Tercapai' => 'tercapai',
                'Tidak Tercapai' => 'tidak',
                default => 'kosong',
            },
            'bar_w' => $isPct && $cap !== null ? max(0, min(100, (float) $cap)) : null,
            'bar_tgt' => $isPct && $tgt !== null ? max(0, min(100, (float) $tgt)) : null,
            'bar_gap' => $gap,
        ];
    });
    $barCount = $barRows->countBy('bar_status');
    $barIsi = $barRows->where('bar_status', '!=', 'kosong')
        ->sortBy(fn ($r) => [$r['bar_status'] === 'tidak' ? 0 : 1, $r['bar_gap'] ?? 0])
        ->values();
    $barKosong = $barRows->where('bar_status', 'kosong')->values();
@endphp
<section class="rounded-2xl border border-gray-200 bg-white px-6 pb-5 pt-5 dark:border-white/10 dark:bg-gray-900" aria-labelledby="capaian-target-judul">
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
        </ul>
    </div>

    @if($barIsi->isNotEmpty())
        <div class="mt-5 hidden grid-cols-[minmax(0,22rem)_minmax(0,1fr)_11rem] gap-5 pb-1 text-xs text-gray-500 md:grid dark:text-gray-400" aria-hidden="true">
            <span>Indikator</span>
            <span class="flex justify-between tabular-nums"><span>0%</span><span>50%</span><span>100%</span></span>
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
                        @if($gap !== null)
                            @php
                                $isPersen = ($barRow['satuan_suffix'] ?? '') === '%';
                                $angka = abs($gap);
                                $poin = $isPersen
                                    ? number_format($angka, 1, ',', '.').' poin'
                                    : (fmod($angka, 1.0) === 0.0 ? number_format($angka, 0, ',', '.') : number_format($angka, 1, ',', '.')).' '.trim($barRow['satuan_suffix'] ?? '');
                                $minimize = ($barRow['target_type'] ?? 'maximize') === 'minimize';
                                $kata = match (true) {
                                    $barRow['bar_status'] === 'tidak' => $minimize ? "{$poin} di atas batas" : "kurang {$poin} dari target",
                                    abs($gap) < 0.05 => 'tepat target',
                                    default => $minimize ? "{$poin} di bawah batas" : "lebih {$poin}",
                                };
                            @endphp
                            <span class="block text-xs font-medium {{ $barRow['bar_status'] === 'tidak' ? 'text-danger-700' : 'text-success-700' }}">{{ $kata }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    @if($barKosong->isNotEmpty())
        <details class="group mt-5 rounded-xl bg-gray-50 px-4 py-3 text-sm leading-6 text-gray-600 dark:bg-white/5 dark:text-gray-400">
            <summary class="cursor-pointer list-none font-semibold text-gray-900 marker:hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-white">
                {{ $barKosong->count() }} indikator belum ada data pada periode ini
                <span class="ml-1 font-normal text-gray-500 group-open:hidden">(lihat daftar)</span>
            </summary>
            <ul class="mt-2 list-disc space-y-0.5 pl-5">
                @foreach($barKosong as $kosong)
                    <li>{{ $kosong['judul'] }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
