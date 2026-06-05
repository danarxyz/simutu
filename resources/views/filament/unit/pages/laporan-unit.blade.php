<x-filament-panels::page>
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
                                <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider w-12 border-r border-gray-200 dark:border-white/10">
                                    No
                                </th>
                                <th scope="col" class="px-4 py-3.5 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider min-w-[280px] border-r border-gray-200 dark:border-white/10">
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
                                    Akumulasi
                                </th>
                                <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider min-w-[160px] border-r border-gray-200 dark:border-white/10">
                                    Status
                                </th>
                                <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider w-28">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        @foreach($tableData as $idx => $row)
                            <tbody x-data="{ expanded: false, chartInit: false }" class="divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                                <tr class="fi-ta-row group transition duration-75 hover:bg-gray-50 dark:hover:bg-white/5">
                                    {{-- No + Toggle --}}
                                    <td class="px-4 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10">
                                        <div class="flex items-center justify-center gap-2">
                                            <span class="text-xs font-medium text-gray-500">{{ $idx + 1 }}</span>
                                            <button
                                                type="button"
                                                @click="expanded = !expanded"
                                                :aria-expanded="expanded.toString()"
                                                aria-label="Lihat detail {{ $row['judul'] }}"
                                                class="rounded-md p-0.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-white/10"
                                            >
                                                <x-heroicon-m-chevron-right class="w-4 h-4 transition duration-200" x-bind:class="{ 'rotate-90': expanded }" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>

                                    {{-- Judul --}}
                                    <td class="px-4 py-4 align-middle border-r border-gray-200 dark:border-white/10">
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
                                            $status = $capaian['status'] ?? null;
                                            $atlStatus = \App\Models\AtlRecord::where([
                                                'mapping_id' => $row['mapping_id'],
                                                'period_month' => $m,
                                                'period_year' => $this->data['tahun'] ?? date('Y')
                                            ])->value('status');

                                            $textColor = 'text-gray-950 dark:text-white';
                                            if ($capaian && $capaian['capaian_persen'] !== null) {
                                                if ($status === 'Tercapai') $textColor = 'text-success-600 dark:text-success-400';
                                                elseif ($status === 'Tidak Tercapai') $textColor = 'text-danger-600 dark:text-danger-400';
                                            }
                                        @endphp
                                        <td class="px-3 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10">
                                            @if($capaian && $capaian['capaian_persen'] !== null)
                                                <div class="flex flex-col items-center">
                                                    <span class="text-sm font-medium {{ $textColor }}">{{ $capaian['capaian_persen'] }}%</span>
                                                    <span class="text-[10px] text-gray-400 dark:text-gray-500 leading-none">{{ number_format($capaian['total_n']) }}/{{ number_format($capaian['total_d']) }}</span>
                                                </div>
                                                
                                                @if($status === 'Tidak Tercapai')
                                                    @php
                                                        $atlYear = $this->data['tahun'] ?? date('Y');
                                                        $atlActionArgs = "{ mapping_id: {$row['mapping_id']}, period_month: {$m}, period_year: {$atlYear} }";
                                                    @endphp
                                                    <div class="mt-1.5 flex justify-center">
                                                        @if($atlStatus === 'reviewed')
                                                            <button
                                                                type="button"
                                                                title="Analisa sudah diverifikasi admin"
                                                                wire:click="mountAction('fillAtl', {{ $atlActionArgs }})"
                                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-success-100 text-success-700 hover:bg-success-200 dark:bg-success-900/40 dark:text-success-300 dark:hover:bg-success-900/60 transition-colors"
                                                            >
                                                                <x-heroicon-m-shield-check class="w-3 h-3 shrink-0" aria-hidden="true" />
                                                                ATL
                                                            </button>
                                                        @elseif($atlStatus === 'submitted')
                                                            <button
                                                                type="button"
                                                                title="Analisa terkirim — menunggu tinjauan admin"
                                                                wire:click="mountAction('fillAtl', {{ $atlActionArgs }})"
                                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-info-100 text-info-700 hover:bg-info-200 dark:bg-info-900/40 dark:text-info-300 dark:hover:bg-info-900/60 transition-colors"
                                                            >
                                                                <x-heroicon-m-check-circle class="w-3 h-3 shrink-0" aria-hidden="true" />
                                                                ATL
                                                            </button>
                                                        @elseif($atlStatus === 'returned')
                                                            <button
                                                                type="button"
                                                                title="Ada masukan dari admin — perlu diperbaiki"
                                                                wire:click="mountAction('fillAtl', {{ $atlActionArgs }})"
                                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-warning-100 text-warning-700 hover:bg-warning-200 dark:bg-warning-900/40 dark:text-warning-300 dark:hover:bg-warning-900/60 transition-colors"
                                                            >
                                                                <x-heroicon-m-exclamation-circle class="w-3 h-3 shrink-0" aria-hidden="true" />
                                                                ATL
                                                            </button>
                                                        @else
                                                            {{-- pending or no record yet --}}
                                                            <button
                                                                type="button"
                                                                title="Belum diisi — klik untuk isi ATL"
                                                                wire:click="mountAction('fillAtl', {{ $atlActionArgs }})"
                                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-danger-100 text-danger-700 hover:bg-danger-200 dark:bg-danger-900/40 dark:text-danger-300 dark:hover:bg-danger-900/70 transition-colors"
                                                            >
                                                                <x-heroicon-m-exclamation-triangle class="w-3 h-3 shrink-0" aria-hidden="true" />
                                                                ATL
                                                            </button>
                                                        @endif
                                                    </div>
                                                @endif
                                            @elseif($capaian && ($capaian['has_inputs'] ?? false))
                                                <div class="flex flex-col items-center cursor-help" title="Data telah diisi oleh unit kerja, tetapi tidak ada pasien/kegiatan (0/0)">
                                                    <span class="text-sm font-medium text-gray-400 dark:text-gray-500">0%</span>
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
                                                    {{ $row['akumulasi_capaian'] }}%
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
                                                <x-filament::badge 
                                                    color="success" 
                                                    size="sm" 
                                                    class="whitespace-normal text-center leading-tight py-1"
                                                >
                                                    Tercapai
                                                </x-filament::badge>
                                            @elseif($row['akumulasi_status'] === 'Tidak Tercapai')
                                                <x-filament::badge 
                                                    color="danger" 
                                                    size="sm" 
                                                    class="whitespace-normal text-center leading-tight py-1"
                                                >
                                                    Tidak Tercapai
                                                </x-filament::badge>
                                            @else
                                                <span class="text-gray-400 text-[11px] font-medium italic">BELUM ADA DATA</span>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Aksi --}}
                                    <td class="px-4 py-4 text-center align-middle">
                                        <div class="flex items-center justify-center">
                                            @if($periodeType === 'triwulan' && $row['akumulasi_status'] === 'Tidak Tercapai')
                                                @php
                                                    $pdsaRecord = \App\Models\PdsaRecord::withoutGlobalScopes()
                                                        ->where('mapping_id', $row['mapping_id'])
                                                        ->where('trigger_quarter', $val)
                                                        ->where('trigger_year_start', (int)($this->data['tahun'] ?? date('Y')))
                                                        ->first();
                                                    
                                                    $pdsaUrl = $pdsaRecord ? \App\Filament\Unit\Resources\PdsaRecordResource::getUrl('edit', ['record' => $pdsaRecord]) : null;
                                                    
                                                    $pdsaLabel = 'Menunggu Akhir TW';
                                                    $pdsaIcon = 'heroicon-m-clock';
                                                    $pdsaColor = 'gray';
                                                    
                                                    if ($pdsaRecord) {
                                                        if (in_array($pdsaRecord->status, ['pending', 'returned'])) {
                                                            $pdsaLabel = 'Isi PDSA';
                                                            $pdsaIcon = 'heroicon-m-pencil-square';
                                                            $pdsaColor = 'warning';
                                                        } else {
                                                            $pdsaLabel = 'Lihat PDSA';
                                                            $pdsaIcon = 'heroicon-m-document-text';
                                                            $pdsaColor = 'primary';
                                                        }
                                                    }
                                                @endphp
                                                
                                                @if($pdsaRecord)
                                                    <x-filament::link
                                                        :color="$pdsaColor"
                                                        tag="a"
                                                        :href="$pdsaUrl"
                                                        size="sm"
                                                        :icon="$pdsaIcon"
                                                        class="font-semibold"
                                                    >
                                                        {{ $pdsaLabel }}
                                                    </x-filament::link>
                                                @else
                                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 text-[11px] font-medium text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-white/5 rounded-md cursor-help" title="Sistem baru akan men-generate form PDSA setelah triwulan terkait berakhir dan dievaluasi.">
                                                        <x-heroicon-m-clock class="w-3.5 h-3.5" aria-hidden="true" />
                                                        {{ $pdsaLabel }}
                                                    </span>
                                                @endif
                                            @else
                                                <x-heroicon-m-check-circle class="w-5 h-5 text-gray-200 dark:text-gray-700" aria-hidden="true" />
                                            @endif
                                        </div>
                                    </td>
                                </tr>

                                {{-- Expanded Row: Chart Tren --}}
                                <tr x-show="expanded" x-cloak>
                                    <td colspan="{{ count($columns) + 6 }}" class="p-0 border-b border-gray-200 dark:border-white/10">
                                        <div x-show="expanded" x-collapse>
                                            <div class="bg-gray-50/50 dark:bg-white/5 p-6">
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
                                                    labels: @js($chartLabels),
                                                    data:   @js($chartDataY),
                                                    target: @js($row['target_value']),
                                                    initChart() {
                                                        if (typeof Chart === 'undefined') {
                                                            let script = document.createElement('script');
                                                            script.src = 'https://cdn.jsdelivr.net/npm/chart.js';
                                                            script.onload = () => this.renderChart();
                                                            document.head.appendChild(script);
                                                        } else {
                                                            this.renderChart();
                                                        }
                                                    },
                                                    renderChart() {
                                                        const isDark = document.documentElement.classList.contains('dark');
                                                        const gridColor  = isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)';
                                                        const labelColor = isDark ? '#9ca3af' : '#4b5563';
                                                        const sysFont    = window.getComputedStyle(document.body).fontFamily || 'inherit';
                                                        const ctx = this.$refs.canvas.getContext('2d');
                                                        
                                                        new Chart(ctx, {
                                                            type: 'line',
                                                            data: {
                                                                labels: this.labels,
                                                                datasets: [
                                                                    {
                                                                        label: 'Target' + (this.target !== null ? ' (' + this.target + '%)' : ''),
                                                                        data: this.labels.map(() => this.target),
                                                                        borderColor: '#1e3a5f',
                                                                        borderWidth: 2,
                                                                        borderDash: [5, 5],
                                                                        pointRadius: 0,
                                                                        fill: false,
                                                                        hidden: this.target === null,
                                                                        order: 2
                                                                    },
                                                                    {
                                                                        label: 'Capaian (%)',
                                                                        data: this.data,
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
                                                                        beginAtZero: true,
                                                                        grace: '5%',
                                                                        grid: { color: gridColor, drawBorder: false },
                                                                        ticks: {
                                                                            color: labelColor,
                                                                            font: { family: sysFont, size: 12 },
                                                                            callback: v => v + '%'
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
                                                                            label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + '%'
                                                                        }
                                                                    }
                                                                }
                                                            }
                                                        });
                                                    }
                                                }"
                                                x-init="$watch('expanded', v => { if(v && !chartInit){ $nextTick(() => { setTimeout(() => { initChart(); }, 150); }); chartInit = true; } })"
                                            >
                                                <div class="flex items-center justify-between mb-4">
                                                    <p class="text-sm font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider flex items-center gap-2">
                                                        <x-heroicon-o-presentation-chart-line class="w-5 h-5 text-primary-500" aria-hidden="true" />
                                                        Tren Capaian Indikator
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
                         <tfoot class="bg-gray-50 dark:bg-white/5 font-semibold">
                             <tr class="divide-x divide-gray-200 dark:divide-white/10 border-t border-gray-200 dark:border-white/10">
                                 <td class="px-4 py-3 text-center"></td>
                                 <td class="px-4 py-3 text-left">Rata-rata Capaian Unit</td>
                                 <td class="px-4 py-3 text-center">—</td>
                                 @foreach($columns as $i => $col)
                                     @php
                                         $periodeType = $data['tampilan_periode'] ?? 'bulanan';
                                         $val = (int)($data['dinamis'] ?? 1);
                                         if ($periodeType === 'bulanan') $m = $val;
                                         elseif ($periodeType === 'triwulan') $m = (($val - 1) * 3) + $i + 1;
                                         elseif ($periodeType === 'semester') $m = (($val - 1) * 6) + $i + 1;
                                         else $m = $i + 1;
                                         
                                         $percentages = [];
                                         $achievedCount = 0;
                                         $totalWithStatus = 0;
                                         foreach ($tableData as $row) {
                                             $c = $row['data_bulanan'][$m] ?? null;
                                             if ($c && $c['capaian_persen'] !== null) {
                                                 $percentages[] = $c['capaian_persen'];
                                                 
                                                 // Check achievement status using the same logic as rows
                                                 $snapshot = \App\Models\IndicatorUnitMapping::withoutGlobalScope(\App\Models\Scopes\UnitScope::class)
                                                     ->find($row['mapping_id'])?->bookIndicator?->snapshot_data ?? [];
                                                 $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
                                                 $targetType = $snapshot['target_type'] ?? 'maximize';
                                                 
                                                 if ($target !== null) {
                                                     $totalWithStatus++;
                                                     $isAchieved = $targetType === 'maximize' 
                                                         ? $c['capaian_persen'] >= $target 
                                                         : $c['capaian_persen'] <= $target;
                                                     if ($isAchieved) {
                                                         $achievedCount++;
                                                     }
                                                 }
                                             }
                                         }
                                         $avgPercent = count($percentages) > 0 ? round(array_sum($percentages) / count($percentages), 2) : null;
                                     @endphp
                                     <td class="px-3 py-3 text-center align-middle">
                                         @if($avgPercent !== null)
                                             <div class="flex flex-col items-center">
                                                 <span class="text-sm text-gray-950 dark:text-white">{{ $avgPercent }}%</span>
                                                 @if($totalWithStatus > 0)
                                                     <span class="text-[9px] text-gray-400 dark:text-gray-500 leading-none mt-0.5">
                                                         {{ $achievedCount }}/{{ $totalWithStatus }} Tercapai
                                                     </span>
                                                 @endif
                                             </div>
                                         @else
                                             <span class="text-gray-300 dark:text-gray-700">—</span>
                                         @endif
                                     </td>
                                 @endforeach
                                 @php
                                     $accumPercentages = [];
                                     $accumAchieved = 0;
                                     $accumTotalWithStatus = 0;
                                     foreach ($tableData as $row) {
                                         if ($row['akumulasi_capaian'] !== null) {
                                             $accumPercentages[] = $row['akumulasi_capaian'];
                                             
                                             $snapshot = \App\Models\IndicatorUnitMapping::withoutGlobalScope(\App\Models\Scopes\UnitScope::class)
                                                 ->find($row['mapping_id'])?->bookIndicator?->snapshot_data ?? [];
                                             $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
                                             $targetType = $snapshot['target_type'] ?? 'maximize';
                                             
                                             if ($target !== null) {
                                                 $accumTotalWithStatus++;
                                                 $isAchieved = $targetType === 'maximize' 
                                                     ? $row['akumulasi_capaian'] >= $target 
                                                     : $row['akumulasi_capaian'] <= $target;
                                                 if ($isAchieved) {
                                                     $accumAchieved++;
                                                 }
                                             }
                                         }
                                     }
                                     $avgAccumPercent = count($accumPercentages) > 0 ? round(array_sum($accumPercentages) / count($accumPercentages), 2) : null;
                                 @endphp
                                 <td class="px-5 py-3 text-center align-middle bg-primary-50/50 dark:bg-primary-500/10">
                                     @if($avgAccumPercent !== null)
                                         <div class="flex flex-col items-center">
                                             <span class="text-sm text-primary-600 dark:text-primary-400">{{ $avgAccumPercent }}%</span>
                                         </div>
                                     @else
                                         <span class="text-gray-300 dark:text-gray-700">—</span>
                                     @endif
                                 </td>
                                 <td class="px-4 py-3 text-center align-middle">
                                     @if($accumTotalWithStatus > 0)
                                         <span class="text-xs text-gray-600 dark:text-gray-400 font-medium">
                                             {{ $accumAchieved }}/{{ $accumTotalWithStatus }} Tercapai
                                         </span>
                                     @else
                                         <span class="text-gray-300 dark:text-gray-700">—</span>
                                     @endif
                                 </td>
                             </tr>
                         </tfoot>
                    </table>
                </div>
            </x-filament::section>

            {{-- Bar Chart Rekapitulasi --}}
            <x-filament::section class="mt-6">
                <x-slot name="heading">
                    Grafik Komparasi Capaian Akumulasi vs Target
                </x-slot>
                
                @php
                    $barLabels = [];
                    $barCapaian = [];
                    $barTarget = [];
                    foreach($tableData as $row) {
                        // Limit text length on X axis so it doesn't overflow wildly
                        $title = strlen($row['judul']) > 35 ? substr($row['judul'], 0, 35) . '...' : $row['judul'];
                        $barLabels[] = $title;
                        $barCapaian[] = $row['akumulasi_capaian'] !== null ? $row['akumulasi_capaian'] : 0;
                        $barTarget[] = $row['target_value'] !== null ? $row['target_value'] : 0;
                    }
                @endphp

                <div
                    x-data="{
                        labels: @js($barLabels),
                        capaian: @js($barCapaian),
                        target: @js($barTarget),
                        initChart() {
                            if (typeof Chart === 'undefined') {
                                let script = document.createElement('script');
                                script.src = 'https://cdn.jsdelivr.net/npm/chart.js';
                                script.onload = () => this.renderChart();
                                document.head.appendChild(script);
                            } else {
                                this.renderChart();
                            }
                        },
                        renderChart() {
                            const isDark = document.documentElement.classList.contains('dark');
                            const gridColor  = isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)';
                            const labelColor = isDark ? '#9ca3af' : '#4b5563';
                            const sysFont    = window.getComputedStyle(document.body).fontFamily || 'inherit';
                            const ctx = this.$refs.barCanvas.getContext('2d');
                            
                            new Chart(ctx, {
                                type: 'bar',
                                data: {
                                    labels: this.labels,
                                    datasets: [
                                        {
                                            label: 'Target (%)',
                                            data: this.target,
                                            backgroundColor: '#1e3a5f',
                                            borderRadius: 4,
                                        },
                                        {
                                            label: 'Capaian Akumulasi (%)',
                                            data: this.capaian,
                                            backgroundColor: '#d97706',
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
                                                callback: v => v + '%'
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
                                                label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + '%'
                                            }
                                        }
                                    }
                                }
                            });
                        }
                    }"
                    x-init="$nextTick(() => { setTimeout(() => { initChart(); }, 200); })"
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
                    Silakan tentukan filter dan tekan <span class="font-semibold not-italic">Tampilkan</span> untuk melihat laporan.
                </p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
