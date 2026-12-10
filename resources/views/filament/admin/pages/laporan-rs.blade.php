<x-filament-panels::page>
    @assets
        @vite('resources/js/chart.js')
        @include('filament.admin.pages.partials.laporan-rs-charts')
    @endassets

    <div class="space-y-6">
        {{-- Pindah cepat antar jenis laporan RS. Menu di sidebar tetap ada. --}}
        @php
            $rsTabs = collect([
                [\App\Filament\Admin\Pages\LaporanRS\LaporanInm::class, 'INM'],
                [\App\Filament\Admin\Pages\LaporanRS\LaporanImpRs::class, 'IMP RS'],
                [\App\Filament\Admin\Pages\LaporanRS\LaporanImpUnit::class, 'IMP Unit'],
            ])->filter(fn ($tab) => $tab[0]::canAccess());
        @endphp
        @if($rsTabs->count() > 1)
            <nav aria-label="Jenis laporan RS" class="inline-flex gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/5">
                @foreach($rsTabs as [$tabClass, $tabLabel])
                    @php $tabActive = $this instanceof $tabClass; @endphp
                    <a href="{{ $tabClass::getUrl() }}" wire:navigate @if($tabActive) aria-current="page" @endif
                       class="inline-flex min-h-9 items-center rounded-lg px-4 text-sm transition {{ $tabActive ? 'bg-white font-semibold text-gray-950 dark:bg-gray-900 dark:text-white' : 'font-medium text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' }}">
                        {{ $tabLabel }}
                    </a>
                @endforeach
            </nav>
        @endif

        @include('filament.admin.pages.partials.laporan-period-context', ['defaultReportPeriod' => $this->defaultReportPeriod])

        {{-- Filter Section --}}
        <x-filament::section collapsible>
            <x-slot name="heading">
                Filter Laporan
            </x-slot>

            <form wire:submit="submit" class="space-y-0">
                <div wire:loading.class="pointer-events-none opacity-60 select-none" wire:target="submit">
                    {{ $this->form }}
                </div>
            </form>
        </x-filament::section>

        @if(count($tableData) > 0)
            {{-- Grafik utama: ringkasan status dan komparasi. Tabel rinci ada di bawahnya. --}}
            <x-filament::section>
                <x-slot name="heading">
                    Grafik Komparasi Capaian RS Akumulasi vs Target
                </x-slot>
                
                @php
                    $statusCount = collect($tableData)->countBy(fn ($r) => match ($r['akumulasi_status']) {
                        'Tercapai' => 'tercapai',
                        'Tidak Tercapai' => 'tidak',
                        default => 'kosong',
                    });
                    $statusParts = [
                        ['#16a34a', 'Tercapai', $statusCount->get('tercapai', 0)],
                        ['#dc2626', 'Tidak Tercapai', $statusCount->get('tidak', 0)],
                        ['#d1d5db', 'Belum Ada Data', $statusCount->get('kosong', 0)],
                    ];
                @endphp

                <div class="mb-4">
                    <div class="flex h-4 w-full overflow-hidden rounded-full bg-gray-100" role="img"
                         aria-label="@foreach($statusParts as [$color, $label, $count]){{ $label }} {{ $count }}. @endforeach">
                        @foreach($statusParts as [$color, $label, $count])
                            <div style="width: {{ $count / count($tableData) * 100 }}%; background: {{ $color }}"></div>
                        @endforeach
                    </div>
                    <div class="mt-2 flex flex-wrap gap-x-6 gap-y-1">
                        @foreach($statusParts as [$color, $label, $count])
                            <span class="flex items-center gap-2 text-sm text-gray-600">
                                <span class="h-3 w-3 rounded-sm" style="background: {{ $color }}"></span>
                                {{ $label }}
                                <span class="text-lg font-semibold tabular-nums text-gray-900">{{ $count }}</span>
                            </span>
                        @endforeach
                    </div>
                </div>

                {{-- Capaian dibanding target: batang = capaian akumulasi, garis tegak = target (hanya satuan persen). --}}
                <div class="mt-5">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Batang menunjukkan capaian akumulasi, garis tegak menunjukkan target.</p>
                    <ul class="mt-3 space-y-3" aria-label="Capaian akumulasi dibanding target per indikator">
                        @foreach($tableData as $barRow)
                            @php
                                $barIsPct  = ($barRow['satuan_suffix'] ?? '') === '%';
                                $barCap    = $barRow['akumulasi_capaian'] ?? null;
                                $barTarget = $barRow['target_value'] ?? null;
                                $barCapW   = $barIsPct && $barCap !== null ? max(0, min(100, (float) $barCap)) : null;
                                $barTgtX   = $barIsPct && $barTarget !== null ? max(0, min(100, (float) $barTarget)) : null;
                                $barGap    = $barIsPct && $barCap !== null && $barTarget !== null ? round((float) $barCap - (float) $barTarget, 1) : null;
                                if ($barGap !== null && ($barRow['target_type'] ?? 'maximize') === 'minimize') {
                                    $barGap = -$barGap;
                                }
                                $barColor  = match ($barRow['akumulasi_status'] ?? null) {
                                    'Tercapai'       => 'bg-success-600',
                                    'Tidak Tercapai' => 'bg-danger-600',
                                    default          => 'bg-gray-300',
                                };
                            @endphp
                            <li class="grid grid-cols-1 items-center gap-1.5 md:grid-cols-[minmax(0,18rem)_minmax(0,1fr)_12rem] md:gap-4">
                                <span class="truncate text-sm font-medium text-gray-900 dark:text-white" title="{{ $barRow['judul'] }}">{{ $barRow['judul'] }}</span>
                                <div class="relative h-5 rounded-md border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5" aria-hidden="true">
                                    @if($barCapW !== null)
                                        <div class="absolute inset-y-0 left-0 rounded-[5px] {{ $barColor }}" style="width: {{ $barCapW }}%"></div>
                                    @endif
                                    @if($barTgtX !== null)
                                        <div class="absolute -top-1 -bottom-1 w-0.5 bg-gray-900 dark:bg-white" style="left: calc({{ $barTgtX }}% - 1px)"></div>
                                    @endif
                                </div>
                                <span class="text-sm tabular-nums md:text-right">
                                    <strong class="font-semibold text-gray-900 dark:text-white">{{ $barCap !== null ? ($barRow['akumulasi_label'] ?? $barCap) : '-' }}</strong>
                                    <span class="text-gray-500 dark:text-gray-400">/ {{ $barRow['target_label'] ?? '-' }}</span>
                                    @if($barGap !== null)
                                        <span class="ml-1 text-xs {{ $barGap >= 0 ? 'text-success-700' : 'text-danger-700' }}">({{ $barGap > 0 ? '+' : '' }}{{ number_format($barGap, 1, ',', '.') }})</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div x-data="{ chartOpen: false }" class="mt-4">
                    <button type="button" @click="chartOpen = !chartOpen" :aria-expanded="chartOpen.toString()"
                        class="inline-flex min-h-10 items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-800 transition-colors hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-700">
                        <x-heroicon-m-chart-bar class="h-4 w-4" aria-hidden="true" />
                        <span x-text="chartOpen ? 'Sembunyikan grafik' : 'Tampilkan grafik komparasi'"></span>
                    </button>
                    <div x-show="chartOpen" x-cloak class="mt-3">
                <div
                    x-data="simutuRsBarChart()"
                    data-rows="{{ json_encode(array_map(fn ($r) => \Illuminate\Support\Arr::only($r, ['judul', 'akumulasi_capaian', 'target_value', 'satuan_suffix']), $tableData)) }}"
                    x-init="
                        $watch('chartOpen', open => { if (open) { $nextTick(() => { setTimeout(() => { initChart(); }, 100); }); } });
                        $wire.on('laporan-loaded', () => { if (chartOpen) { $nextTick(() => { initChart(); }); } });
                    "
                >
                    <div class="w-full" style="height: {{ max(240, count($tableData) * 44 + 80) }}px">
                        <canvas wire:ignore x-ref="barCanvas" role="img" aria-label="Capaian akumulasi tiap indikator dibanding target. Angka rinci ada di tabel di bawah."></canvas>
                    </div>
                </div>
                    </div>
                </div>
            </x-filament::section>

            {{-- Tabel rinci --}}
            <x-filament::section class="fi-section-table">
                <div class="overflow-x-auto -mx-6 -my-6 rounded-xl overflow-hidden">
                    <x-compact-html>
                    <table class="w-full text-sm divide-y divide-gray-200 dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                <th scope="col" data-sticky-column="number" class="sticky left-0 z-30 w-12 min-w-12 bg-gray-50 px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:bg-gray-900 dark:text-gray-400 uppercase tracking-wider border-r border-gray-200 shadow-[1px_0_0_0_#e5e7eb] dark:border-white/10 dark:shadow-[1px_0_0_0_rgba(255,255,255,0.1)]">
                                    No
                                </th>
                                <th scope="col" data-sticky-column="indicator" class="sticky left-12 z-30 w-[280px] min-w-[280px] bg-gray-50 px-4 py-3.5 text-left text-xs font-semibold text-gray-500 dark:bg-gray-900 dark:text-gray-400 uppercase tracking-wider border-r border-gray-200 shadow-[1px_0_0_0_#e5e7eb] dark:border-white/10 dark:shadow-[1px_0_0_0_rgba(255,255,255,0.1)]">
                                    Indikator
                                </th>
                                <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider w-24 border-r border-gray-200 dark:border-white/10">
                                    Target
                                </th>
                                @foreach($columns as $col)
                                    <th scope="col" class="px-3 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider min-w-[80px] border-r border-gray-200 dark:border-white/10">
                                        {{ $col }}
                                    </th>
                                @endforeach
                                <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-primary-600 dark:text-primary-400 uppercase tracking-wider min-w-[100px] border-r border-gray-200 dark:border-white/10">
                                    Akumulasi RS
                                </th>
                                <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider min-w-[160px] border-r border-gray-200 dark:border-white/10">
                                    Status RS
                                </th>
                            </tr>
                        </thead>
                        @foreach($tableData as $idx => $row)
                            <tbody x-data="{ expanded: false, chartInit: false }" class="divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                                <tr class="fi-ta-row group transition duration-75 hover:bg-gray-50 dark:hover:bg-white/5">
                                    {{-- No + Toggle --}}
                                    <td data-sticky-column="number" class="sticky left-0 z-20 w-12 min-w-12 bg-white px-4 py-4 text-center align-middle border-r border-gray-200 shadow-[1px_0_0_0_#e5e7eb] group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-gray-800 dark:border-white/10 dark:shadow-[1px_0_0_0_rgba(255,255,255,0.1)]">
                                        <div class="flex items-center justify-center gap-2">
                                            <span class="text-xs font-medium text-gray-500">{{ $idx + 1 }}</span>
                                            <button
                                                type="button"
                                                @click.stop="expanded = !expanded"
                                                :aria-expanded="expanded.toString()"
                                                aria-label="Lihat detail {{ $row['judul'] }}"
                                                class="rounded-md p-0.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-white/10"
                                            >
                                                <x-heroicon-m-chevron-right class="w-4 h-4 transition duration-200" x-bind:class="{ 'rotate-90': expanded }" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>

                                    {{-- Judul --}}
                                    <td data-sticky-column="indicator" class="sticky left-12 z-20 w-[280px] min-w-[280px] bg-white px-4 py-4 align-middle border-r border-gray-200 shadow-[1px_0_0_0_#e5e7eb] group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-gray-800 dark:border-white/10 dark:shadow-[1px_0_0_0_rgba(255,255,255,0.1)]">
                                        <div class="flex flex-col">
                                            <div class="flex items-center gap-1.5 leading-tight">
                                                <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $row['judul'] }}</span>
                                                @if(($row['target_type'] ?? 'maximize') === 'minimize')
                                                    <span class="shrink-0 text-[9px] text-gray-400 px-1 py-0.5 rounded
                                                                 border border-gray-200 bg-gray-50 font-normal"
                                                          title="Target: nilai serendah mungkin">
                                                        ↓ min
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="text-[11px] text-gray-400 dark:text-gray-500 font-mono mt-0.5 tracking-tight">{{ $row['kode'] }}</span>
                                        </div>
                                    </td>

                                    {{-- Target --}}
                                    <td class="px-4 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400">
                                            {{ $row['target_label'] }}
                                        </span>
                                    </td>

                                    {{-- Kolom per Bulan --}}
                                    @foreach($columns as $i => $col)
                                        @php
                                            $periodeType = $data['tampilan_periode'] ?? 'bulanan';
                                            $val = (int)($data['dinamis'] ?? 1);
                                            if ($periodeType === 'bulanan') $m = $val;
                                            elseif ($periodeType === 'triwulan') $m = (($val - 1) * 3) + $i + 1;
                                            elseif ($periodeType === 'semester') $m = (($val - 1) * 6) + $i + 1;
                                            else $m = $i + 1;
                                            
                                            $capaian = $row['data_bulanan'][$m] ?? null;

                                            $textColor = 'text-gray-950 dark:text-white';
                                            if ($capaian && $capaian['capaian_persen'] !== null) {
                                                if ($capaian['status'] === 'Tercapai') $textColor = 'text-success-600 dark:text-success-400';
                                                elseif ($capaian['status'] === 'Tidak Tercapai') $textColor = 'text-danger-600 dark:text-danger-400';
                                            }
                                        @endphp
                                        <td class="px-3 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10">
                                            @if($capaian && $capaian['capaian_persen'] !== null)
                                                <div class="flex flex-col items-center">
                                                    <span class="text-sm font-medium {{ $textColor }}">{{ $capaian['capaian_label'] ?? $capaian['capaian_persen'] }}</span>
                                                    <span class="text-[10px] text-gray-400 dark:text-gray-500 leading-none">{{ number_format($capaian['total_n']) }}/{{ number_format($capaian['total_d']) }}</span>
                                                </div>
                                            @elseif($capaian && ($capaian['has_inputs'] ?? false))
                                                <div class="flex flex-col items-center cursor-help" title="Data telah diisi oleh unit kerja, tetapi tidak ada pasien/kegiatan (0/0)">
                                                    <span class="text-sm font-medium text-gray-400 dark:text-gray-500">&mdash;</span>
                                                    <span class="text-[10px] text-gray-400 dark:text-gray-500 leading-none">0/0</span>
                                                </div>
                                            @else
                                                <span class="text-xs text-gray-400 dark:text-gray-500 cursor-help font-medium italic" title="Petugas belum menginput data untuk bulan ini">
                                                    Belum diisi
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach

                                    {{-- Akumulasi --}}
                                    <td class="px-5 py-4 text-center align-middle bg-primary-50/50 dark:bg-primary-500/10 border-r border-gray-200 dark:border-white/10 min-w-[110px]">
                                        @if($row['akumulasi_capaian'] !== null)
                                            <div class="flex flex-col items-center justify-center">
                                                <span class="text-lg font-bold tracking-tight
                                                    @if($row['akumulasi_status'] === 'Tercapai') text-success-600 dark:text-success-400
                                                    @elseif($row['akumulasi_status'] === 'Tidak Tercapai') text-danger-600 dark:text-danger-400
                                                    @else text-gray-950 dark:text-white @endif">
                                                    {{ $row['akumulasi_label'] ?? $row['akumulasi_capaian'] }}
                                                </span>
                                                <span class="text-[11px] font-bold text-gray-500 dark:text-gray-400 tabular-nums">
                                                    {{ number_format($row['total_n']) }} / {{ number_format($row['total_d']) }}
                                                </span>
                                            </div>
                                        @else
                                            <span class="text-gray-300 dark:text-gray-700 text-sm">-</span>
                                        @endif
                                    </td>

                                    {{-- Status --}}
                                    <td class="px-4 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10 min-w-[160px]">
                                        <div class="flex items-center justify-center">
                                            @if($row['akumulasi_status'] === 'Tercapai')
                                                <x-filament::badge color="success" size="sm" class="whitespace-normal text-center leading-tight py-1">
                                                    Tercapai
                                                </x-filament::badge>
                                            @elseif($row['akumulasi_status'] === 'Tidak Tercapai')
                                                <x-filament::badge color="danger" size="sm" class="whitespace-normal text-center leading-tight py-1">
                                                    Tidak Tercapai
                                                </x-filament::badge>
                                            @else
                                                <span class="text-gray-400 text-[11px] font-medium italic">BELUM ADA DATA</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>

                                {{-- Expanded Row: Unit Breakdowns and Chart --}}
                                <tr x-show="expanded" x-cloak>
                                    <td colspan="{{ count($columns) + 5 }}" class="p-0 border-b border-gray-200 dark:border-white/10">
                                        <div x-show="expanded" x-collapse>
                                            <div class="bg-gray-50 dark:bg-white/5 p-6 border-t-2 border-gray-100 dark:border-gray-800">
                                                
                                                {{-- Table Breakdown per Unit --}}
                                                <div class="mb-8">
                                                    <p class="text-sm font-bold text-gray-700 dark:text-gray-300 mb-3 flex items-center gap-2">
                                                        <x-heroicon-o-users class="w-5 h-5 text-primary-500" aria-hidden="true" />
                                                        Breakdown Capaian Per Unit - {{ $row['judul'] }}
                                                    </p>
                                                    <div class="border border-gray-200 dark:border-white/10 rounded-lg overflow-hidden">
                                                        <table class="w-full text-xs divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                                                            <thead class="bg-gray-100 dark:bg-white/5">
                                                                <tr>
                                                                    <th class="px-3 py-2 text-left font-medium text-gray-500 dark:text-gray-400 border-r border-gray-200 dark:border-white/10">Unit Kerja</th>
                                                                    @foreach($columns as $col)
                                                                        <th class="px-2 py-2 text-center font-medium text-gray-500 dark:text-gray-400 border-r border-gray-200 dark:border-white/10">{{ $col }}</th>
                                                                    @endforeach
                                                                    <th class="px-3 py-2 text-center font-medium text-gray-500 dark:text-gray-400 border-r border-gray-200 dark:border-white/10">Akumulasi</th>
                                                                    <th class="px-3 py-2 text-center font-medium text-gray-500 dark:text-gray-400">Status</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                                                @foreach($row['units'] as $unit)
                                                                    <tr>
                                                                        <td class="px-3 py-2 font-medium text-gray-900 dark:text-white border-r border-gray-200 dark:border-white/10">
                                                                            {{ $unit['unit_name'] }}
                                                                        </td>
                                                                        @foreach($columns as $i => $col)
                                                                            @php
                                                                                $periodeType = $data['tampilan_periode'] ?? 'bulanan';
                                                                                $val = (int)($data['dinamis'] ?? 1);
                                                                                if ($periodeType === 'bulanan') $m = $val;
                                                                                elseif ($periodeType === 'triwulan') $m = (($val - 1) * 3) + $i + 1;
                                                                                elseif ($periodeType === 'semester') $m = (($val - 1) * 6) + $i + 1;
                                                                                else $m = $i + 1;
                                                                                
                                                                                $uCapaian = $unit['data_bulanan'][$m] ?? null;
                                                                                $uColor = 'text-gray-700 dark:text-gray-300';
                                                                                if ($uCapaian && $uCapaian['capaian_persen'] !== null) {
                                                                                    if ($uCapaian['status'] === 'Tercapai') $uColor = 'text-success-600 dark:text-success-400';
                                                                                    elseif ($uCapaian['status'] === 'Tidak Tercapai') $uColor = 'text-danger-600 dark:text-danger-400';
                                                                                }
                                                                            @endphp
                                                                            <td class="px-2 py-2 text-center border-r border-gray-200 dark:border-white/10">
                                                                                @if($uCapaian && $uCapaian['capaian_persen'] !== null)
                                                                                    <span class="font-semibold {{ $uColor }}">{{ $uCapaian['capaian_label'] ?? $uCapaian['capaian_persen'] }}</span>
                                                                                    <div class="text-[9px] text-gray-400">{{ number_format($uCapaian['total_n']) }}/{{ number_format($uCapaian['total_d']) }}</div>
                                                                                @elseif($uCapaian && ($uCapaian['has_inputs'] ?? false))
                                                                                    <div class="flex flex-col items-center cursor-help" title="Data telah diisi oleh unit kerja, tetapi tidak ada pasien/kegiatan (0/0)">
                                                                                        <span class="font-semibold text-gray-400 dark:text-gray-500">&mdash;</span>
                                                                                        <span class="text-[9px] text-gray-400 dark:text-gray-500 leading-none">0/0</span>
                                                                                    </div>
                                                                                @else
                                                                                    <span class="text-xs text-gray-400 dark:text-gray-500 cursor-help font-medium italic" title="Petugas belum menginput data untuk bulan ini">
                                                                                        Belum diisi
                                                                                    </span>
                                                                                @endif
                                                                            </td>
                                                                        @endforeach
                                                                        <td class="px-3 py-2 text-center border-r border-gray-200 dark:border-white/10">
                                                                            @if($unit['akumulasi_capaian'] !== null)
                                                                                <div class="flex flex-col items-center justify-center">
                                                                                    <span class="font-bold
                                                                                        @if($unit['akumulasi_status'] === 'Tercapai') text-success-600 dark:text-success-400
                                                                                        @elseif($unit['akumulasi_status'] === 'Tidak Tercapai') text-danger-600 dark:text-danger-400
                                                                                        @else text-gray-500 @endif">
                                                                                        {{ $unit['akumulasi_label'] ?? $unit['akumulasi_capaian'] }}
                                                                                    </span>
                                                                                    <span class="text-[11px] font-bold text-gray-500 dark:text-gray-400 tabular-nums">
                                                                                        {{ number_format($unit['total_n']) }} / {{ number_format($unit['total_d']) }}
                                                                                    </span>
                                                                                </div>
                                                                            @else
                                                                                <span class="text-gray-300">-</span>
                                                                            @endif
                                                                        </td>
                                                                        <td class="px-3 py-2 text-center">
                                                                            @if($unit['akumulasi_status'] === 'Tercapai')
                                                                                <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-success-100 text-success-700 dark:bg-success-900/30 dark:text-success-400">Tercapai</span>
                                                                            @elseif($unit['akumulasi_status'] === 'Tidak Tercapai')
                                                                                <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-danger-100 text-danger-700 dark:bg-danger-900/30 dark:text-danger-400">Tidak Tercapai</span>
                                                                            @else
                                                                                <span class="text-gray-300 text-[10px]">-</span>
                                                                            @endif
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>

                                                {{-- Chart Tren --}}
                                                @php
                                                    $chartLabels = [];
                                                    $chartDataY  = [];
                                                    foreach($columns as $i => $col) {
                                                        $chartLabels[] = $col;
                                                        $periodeType = $data['tampilan_periode'] ?? 'bulanan';
                                                        $val = (int)($data['dinamis'] ?? 1);
                                                        if ($periodeType === 'bulanan') $m = $val;
                                                        elseif ($periodeType === 'triwulan') $m = (($val - 1) * 3) + $i + 1;
                                                        elseif ($periodeType === 'semester') $m = (($val - 1) * 6) + $i + 1;
                                                        else $m = $i + 1;
                                                        $c = $row['data_bulanan'][$m] ?? null;
                                                        $chartDataY[] = ($c && $c['capaian_persen'] !== null) ? $c['capaian_persen'] : null;
                                                    }
                                                @endphp

                                                <div
                                                    x-data="simutuRsTrendChart()"
                                                    data-trend="{{ json_encode(['labels' => $chartLabels, 'data' => $chartDataY, 'target' => $row['target_value'], 'suffix' => $row['satuan_suffix'] ?? '%']) }}"
                                                    x-init="
                                                        $watch('expanded', v => { if(v){ $nextTick(() => { setTimeout(() => { initChart(); }, 150); }); } });
                                                        $wire.on('laporan-loaded', () => { if(expanded){ $nextTick(() => { initChart(); }); } });
                                                    "
                                                >
                                                    <div class="flex items-center justify-between mb-4">
                                                        <p class="text-sm font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider flex items-center gap-2">
                                                            <x-heroicon-o-presentation-chart-line class="w-5 h-5 text-primary-500" aria-hidden="true" />
                                                            Tren Capaian RS - {{ $row['judul'] }}
                                                        </p>
                                                    </div>
                                                    <div class="h-[280px] w-full bg-white dark:bg-gray-900 border border-gray-200 dark:border-white/10 rounded-xl p-4 ">
                                                        <canvas x-ref="canvas"></canvas>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        @endforeach
                    </table>
                    </x-compact-html>
                </div>
            </x-filament::section>

        @else
            <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center">
                <x-heroicon-o-document-chart-bar class="mx-auto mb-3 h-10 w-10 text-gray-400" aria-hidden="true" />
                <p class="text-sm leading-5 text-gray-700">Belum ada indikator atau data untuk periode yang dipilih.</p>
                <p class="mt-1 text-xs text-gray-600">Pilih periode lain atau periksa pemetaan indikator pada buku yang aktif.</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
