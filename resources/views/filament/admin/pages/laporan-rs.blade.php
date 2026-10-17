<x-filament-panels::page>
    @assets
        @vite('resources/js/chart.js')
    @endassets

    <div class="space-y-6">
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

        {{-- Table Area --}}
        @if(count($tableData) > 0)
            <x-filament::section class="fi-section-table">
                <div class="overflow-x-auto -mx-6 -my-6 rounded-xl overflow-hidden">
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
                                            <span class="text-gray-300 dark:text-gray-700 text-sm">—</span>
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
                                                                                <span class="text-gray-300">—</span>
                                                                            @endif
                                                                        </td>
                                                                        <td class="px-3 py-2 text-center">
                                                                            @if($unit['akumulasi_status'] === 'Tercapai')
                                                                                <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-success-100 text-success-700 dark:bg-success-900/30 dark:text-success-400">Tercapai</span>
                                                                            @elseif($unit['akumulasi_status'] === 'Tidak Tercapai')
                                                                                <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-danger-100 text-danger-700 dark:bg-danger-900/30 dark:text-danger-400">Tidak Tercapai</span>
                                                                            @else
                                                                                <span class="text-gray-300 text-[10px]">—</span>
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
                                                    x-data="{
                                                        rowIndex: {{ $idx }},
                                                        getChartData() {
                                                            const rows = this.$wire.tableData || [];
                                                            const cols = this.$wire.columns || [];
                                                            const formData = this.$wire.data || {};
                                                            const periodeType = formData.tampilan_periode || 'tahunan';
                                                            const dinamis = parseInt(formData.dinamis) || 1;
                                                            const row = rows[this.rowIndex];
                                                            if (!row) return { labels: [], data: [], target: null, suffix: '%' };
                                                            const labels = [];
                                                            const data = [];
                                                            cols.forEach((col, i) => {
                                                                labels.push(col);
                                                                let m;
                                                                if (periodeType === 'bulanan') m = dinamis;
                                                                else if (periodeType === 'triwulan') m = (dinamis - 1) * 3 + i + 1;
                                                                else if (periodeType === 'semester') m = (dinamis - 1) * 6 + i + 1;
                                                                else m = i + 1;
                                                                const c = row.data_bulanan ? (row.data_bulanan[m] ?? null) : null;
                                                                data.push(c && c.capaian_persen !== null ? c.capaian_persen : null);
                                                            });
                                                            return { labels, data, target: row.target_value, suffix: row.satuan_suffix ?? '%' };
                                                        },
                                                        initChart() {
                                                            this.renderChart();
                                                        },
                                                        renderChart() {
                                                            const { labels, data, target, suffix } = this.getChartData();

                                                            // Skala Y adaptif: zoom ke rentang data, tapi target tetap tampak.
                                                            const points = data.filter(v => v !== null && v !== undefined);
                                                            if (target !== null && target !== undefined) points.push(target);
                                                            let yMin, yMax;
                                                            if (points.length) {
                                                                const lo = Math.min(...points);
                                                                const hi = Math.max(...points);
                                                                const pad = Math.max((hi - lo) * 0.15, 2); // min padding 2% agar tak terlalu sempit
                                                                yMin = Math.max(0, Math.floor(lo - pad));
                                                                yMax = Math.ceil(hi + pad);
                                                            }

                                                            const isDark = document.documentElement.classList.contains('dark');
                                                            const gridColor  = isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)';
                                                            const labelColor = isDark ? '#9ca3af' : '#4b5563';
                                                            const sysFont    = window.getComputedStyle(document.body).fontFamily || 'inherit';
                                                            const ctx = this.$refs.canvas.getContext('2d');
                                                            const existing = Chart.getChart(ctx);
                                                            if (existing) existing.destroy();
                                                            
                                                            new Chart(ctx, {
                                                                type: 'line',
                                                                data: {
                                                                    labels: labels,
                                                                    datasets: [
                                                                        {
                                                                            label: 'Target' + (target !== null ? ' (' + target + suffix + ')' : ''),
                                                                            data: labels.map(() => target),
                                                                            borderColor: '#1e3a5f',
                                                                            borderWidth: 2,
                                                                            borderDash: [5, 5],
                                                                            pointRadius: 0,
                                                                            fill: false,
                                                                            hidden: target === null,
                                                                            order: 2
                                                                        },
                                                                        {
                                                                            label: 'Capaian RS' + (suffix.trim() ? ' (' + suffix.trim() + ')' : ''),
                                                                            data: data,
                                                                            borderColor: '#d97706',
                                                                            borderWidth: 2.5,
                                                                            tension: 0,
                                                                            fill: false,
                                                                            pointBackgroundColor: '#ffffff',
                                                                            pointBorderColor: '#d97706',
                                                                            pointBorderWidth: 2,
                                                                            pointRadius: 5,
                                                                            pointHoverRadius: 7,
                                                                            spanGaps: true,
                                                                            order: 1
                                                                        }
                                                                    ]
                                                                },
                                                                options: {
                                                                    responsive: true,
                                                                    maintainAspectRatio: false,
                                                                    interaction: { mode: 'index', intersect: false },
                                                                    layout: {
                                                                        padding: { top: 10, right: 20, bottom: 10, left: 10 }
                                                                    },
                                                                    scales: {
                                                                        x: {
                                                                            grid: { color: gridColor, drawBorder: false },
                                                                            ticks: { color: labelColor, font: { family: sysFont, size: 12 } },
                                                                        },
                                                                        y: {
                                                                            min: yMin,
                                                                            max: yMax,
                                                                            grid: { color: gridColor, drawBorder: false },
                                                                            ticks: {
                                                                                color: labelColor,
                                                                                font: { family: sysFont, size: 12 },
                                                                                callback: v => v + suffix
                                                                            }
                                                                        }
                                                                    },
                                                                    plugins: {
                                                                        legend: {
                                                                            display: true,
                                                                            position: 'bottom',
                                                                            labels: { color: labelColor, font: { family: sysFont, size: 13 }, usePointStyle: true, boxWidth: 8, padding: 20 }
                                                                        },
                                                                        tooltip: {
                                                                            backgroundColor: isDark ? '#1f2937' : '#ffffff',
                                                                            titleColor: isDark ? '#f3f4f6' : '#111827',
                                                                            bodyColor: isDark ? '#d1d5db' : '#374151',
                                                                            borderColor: isDark ? '#374151' : '#e5e7eb',
                                                                            borderWidth: 1,
                                                                            padding: 12,
                                                                            boxPadding: 6,
                                                                            callbacks: {
                                                                                label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + suffix
                                                                            }
                                                                        }
                                                                    }
                                                                }
                                                            });
                                                        }
                                                    }"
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
                                                    <div class="h-[280px] w-full bg-white dark:bg-gray-900 border border-gray-200 dark:border-white/10 rounded-xl p-4 shadow-sm">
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
                </div>
            </x-filament::section>

            {{-- Bar Chart Rekapitulasi --}}
            <x-filament::section class="mt-6">
                <x-slot name="heading">
                    Grafik Komparasi Capaian RS Akumulasi vs Target
                </x-slot>
                
                @php
                    $barLabels = [];
                    $barCapaian = [];
                    $barTarget = [];
                    foreach($tableData as $row) {
                        $title = strlen($row['judul']) > 35 ? substr($row['judul'], 0, 35) . '...' : $row['judul'];
                        $barLabels[] = $title;
                        $barCapaian[] = $row['akumulasi_capaian'] !== null ? $row['akumulasi_capaian'] : 0;
                        $barTarget[] = $row['target_value'] !== null ? $row['target_value'] : 0;
                    }
                @endphp

                <div
                    x-data="{
                        initChart() {
                            this.renderChart();
                        },
                        renderChart() {
                            const tableData = this.$wire.tableData || [];
                            const labels = tableData.map(r => r.judul && r.judul.length > 35 ? r.judul.substring(0, 35) + '...' : (r.judul || ''));
                            const capaian = tableData.map(r => r.akumulasi_capaian !== null && r.akumulasi_capaian !== undefined ? r.akumulasi_capaian : 0);
                            const target = tableData.map(r => r.target_value !== null && r.target_value !== undefined ? r.target_value : 0);
                            const suffixes = tableData.map(r => r.satuan_suffix ?? '%');
                            const uniqSuffix = [...new Set(suffixes)];
                            const axisSuffix = uniqSuffix.length === 1 ? uniqSuffix[0] : '';

                            const isDark = document.documentElement.classList.contains('dark');
                            const gridColor  = isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)';
                            const labelColor = isDark ? '#9ca3af' : '#4b5563';
                            const sysFont    = window.getComputedStyle(document.body).fontFamily || 'inherit';
                            const ctx = this.$refs.barCanvas.getContext('2d');
                            const existing = Chart.getChart(ctx);
                            if (existing) existing.destroy();
                            
                            new Chart(ctx, {
                                type: 'bar',
                                data: {
                                    labels: labels,
                                    datasets: [
                                        {
                                            label: 'Target',
                                            data: target,
                                            backgroundColor: '#1e3a5f', // Merah untuk target
                                            borderRadius: 4,
                                        },
                                        {
                                            label: 'Capaian Akumulasi RS',
                                            data: capaian,
                                            backgroundColor: '#d97706', // Biru solid untuk capaian
                                            borderRadius: 4,
                                        }
                                    ]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    layout: { padding: { top: 10, right: 10, bottom: 10, left: 10 } },
                                    scales: {
                                        x: {
                                            grid: { display: false },
                                            ticks: { color: labelColor, font: { family: sysFont, size: 11 }, maxRotation: 45, minRotation: 45 },
                                        },
                                        y: {
                                            beginAtZero: true,
                                            grace: '5%',
                                            grid: { color: gridColor, drawBorder: false },
                                            ticks: {
                                                color: labelColor,
                                                font: { family: sysFont, size: 12 },
                                                callback: v => v + axisSuffix
                                            }
                                        }
                                    },
                                    plugins: {
                                        legend: {
                                            display: true,
                                            position: 'top',
                                            labels: { color: labelColor, font: { family: sysFont, size: 13 }, usePointStyle: true, boxWidth: 8, padding: 20 }
                                        },
                                        tooltip: {
                                            backgroundColor: isDark ? '#1f2937' : '#ffffff',
                                            titleColor: isDark ? '#f3f4f6' : '#111827',
                                            bodyColor: isDark ? '#d1d5db' : '#374151',
                                            borderColor: isDark ? '#374151' : '#e5e7eb',
                                            borderWidth: 1,
                                            padding: 12,
                                            boxPadding: 6,
                                            callbacks: {
                                                label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + (suffixes[ctx.dataIndex] ?? '')
                                            }
                                        }
                                    }
                                }
                            });
                        }
                    }"
                    x-init="
                        $nextTick(() => { setTimeout(() => { initChart(); }, 200); });
                        $wire.on('laporan-loaded', () => { $nextTick(() => { initChart(); }); });
                    "
                >
                    <div class="h-[400px] w-full">
                        <canvas x-ref="barCanvas"></canvas>
                    </div>
                </div>
            </x-filament::section>
        @else
            <div class="rounded-xl border border-dashed border-gray-300 dark:border-gray-700 p-12 text-center">
                <x-heroicon-o-document-chart-bar class="mx-auto mb-3 h-12 w-12 text-gray-300 dark:text-gray-600" aria-hidden="true" />
                <p class="text-sm text-gray-500 dark:text-gray-400 italic">
                    Silakan tentukan filter periode dan tekan <span class="font-semibold not-italic">Tampilkan</span> untuk melihat laporan tingkat RS.
                </p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
