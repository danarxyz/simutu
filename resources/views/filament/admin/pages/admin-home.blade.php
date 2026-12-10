<x-filament-panels::page>

    @php
        $setup = $this->setupStatus;
    @endphp

    @unless($setup['is_ready'])
        <div class="space-y-5">
            <div class="rounded-lg border border-amber-200 bg-white p-5 ">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="max-w-2xl">
                        <div class="mb-3 inline-flex items-center gap-2 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-800">
                            <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            {{ $setup['status_label'] }}
                        </div>
                        <h2 class="text-xl font-semibold tracking-normal text-gray-950">Sistem belum siap digunakan.</h2>
                        <p class="mt-2 text-sm leading-6 text-gray-600">
                            Selesaikan setup awal untuk mulai mengumpulkan data mutu rumah sakit.
                        </p>
                        <div class="mt-4 max-w-md">
                            <div class="mb-1.5 flex items-center justify-between text-xs">
                                <span class="font-medium text-gray-700">Kondisi Sistem</span>
                                <span class="text-gray-500">{{ $setup['completed_steps'] }} dari {{ $setup['total_steps'] }} langkah selesai</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                                <div class="h-full rounded-full bg-amber-500" style="width: {{ $setup['progress_percent'] }}%"></div>
                            </div>
                        </div>
                    </div>

                    @if($setup['next_action'])
                        <div class="w-full rounded-lg border border-gray-100 bg-gray-50 p-3 lg:w-64">
                            <div class="mb-2 text-xs font-medium text-gray-500">Langkah berikutnya</div>
                            <a href="{{ $setup['next_action']['url'] }}"
                               class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2">
                                <x-heroicon-m-arrow-right-circle class="h-4 w-4" aria-hidden="true" />
                                {{ $setup['next_action']['label'] }}
                            </a>
                        </div>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
                <div class="lg:col-span-3">
                    <div class="rounded-lg border border-gray-100 bg-white p-4 ">
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Status Setup</h3>
                                <p class="mt-1 text-xs text-gray-500">Checklist ini hilang otomatis setelah sistem siap beroperasi.</p>
                            </div>
                            <span class="rounded-full bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-600">
                                {{ collect($setup['items'])->where('ready', true)->count() }}/{{ count($setup['items']) }}
                            </span>
                        </div>

                        <div class="divide-y divide-gray-100">
                            @foreach($setup['items'] as $item)
                                <div class="py-3 first:pt-0 last:pb-0">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex min-w-0 items-start gap-3">
                                        @if($item['ready'])
                                            <span class="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-green-50 text-green-600">
                                                <x-heroicon-m-check class="h-4 w-4" aria-hidden="true" />
                                            </span>
                                        @else
                                            <span class="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-red-50 text-red-500">
                                                <x-heroicon-m-x-mark class="h-4 w-4" aria-hidden="true" />
                                            </span>
                                        @endif
                                            <div class="min-w-0">
                                                <div class="truncate text-sm font-medium {{ $item['ready'] ? 'text-gray-700' : 'text-gray-950' }}">
                                                    {{ $item['label'] }}
                                                </div>
                                                <div class="mt-0.5 text-xs leading-5 text-gray-500">{{ $item['summary'] }}</div>

                                                @if(! $item['ready'] && count($item['dependencies']) > 0)
                                                    <div class="mt-2 rounded-md bg-gray-50 px-3 py-2">
                                                        <div class="mb-1 text-[11px] font-medium uppercase tracking-wide text-gray-400">Membutuhkan</div>
                                                        <div class="flex flex-wrap gap-1.5">
                                                            @foreach($item['dependencies'] as $dependency => $ready)
                                                                <span class="inline-flex items-center gap-1 rounded-full bg-white px-2 py-1 text-xs {{ $ready ? 'text-green-700 ring-1 ring-green-100' : 'text-red-700 ring-1 ring-red-100' }}">
                                                                    @if($ready)
                                                                        <x-heroicon-m-check class="h-3 w-3" aria-hidden="true" />
                                                                    @else
                                                                        <x-heroicon-m-x-mark class="h-3 w-3" aria-hidden="true" />
                                                                    @endif
                                                                    {{ $dependency }}
                                                                </span>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex flex-shrink-0 flex-col items-end gap-1">
                                            <span class="text-xs {{ $item['ready'] ? 'text-green-600' : 'text-red-600' }}">
                                                {{ $item['ready'] ? 'Selesai' : 'Belum' }}
                                            </span>
                                            <span class="text-xs text-gray-400">{{ $item['metric'] }}</span>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="rounded-lg border border-gray-100 bg-white p-4 ">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Yang masih diperlukan</h3>
                                <p class="mt-1 text-xs text-gray-500">Perkiraan waktu selesai setup: {{ $setup['estimated_minutes'] }} menit.</p>
                            </div>
                            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700">
                                {{ count($setup['remaining_items']) }} item
                            </span>
                        </div>

                        <div class="mt-4 space-y-3">
                            @foreach($setup['remaining_items'] as $item)
                                <div class="rounded-lg border border-gray-100 bg-gray-50 p-3">
                                    <div class="flex items-start gap-2.5">
                                        <x-heroicon-m-exclamation-circle class="mt-0.5 h-4 w-4 flex-shrink-0 text-amber-600" aria-hidden="true" />
                                        <div class="min-w-0">
                                            <div class="text-sm font-medium text-gray-900">{{ $item['label'] }}</div>
                                            <div class="mt-0.5 text-xs text-gray-500">{{ $item['metric'] }}</div>
                                            @if(count($item['blocked_by']) > 0)
                                                <div class="mt-2 text-xs text-gray-500">
                                                    Belum tersedia karena: <span class="font-medium text-gray-700">{{ implode(', ', $item['blocked_by']) }}</span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
        @php
        $mp       = $this->monthProgress;
        $daysLeft = $mp['days_remaining'];
        $today    = \Carbon\Carbon::today();
        $allItems = $this->triageItems;

        $segera   = collect($allItems)->where('group', 'segera')->values();
        $hariIni  = collect($allItems)->where('group', 'hari_ini')->values();
        $lainnya  = collect($allItems)->where('group', 'lainnya')->values();
        $total    = count($allItems);

        $emptyUnits = collect($this->todayUnitStatus)->where('status', 'empty')->where('total', '>', 0);
    @endphp

    {{-- Deadline Banner --}}
    @if($daysLeft <= 7)
        <div class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-heroicon-m-exclamation-triangle class="h-4 w-4 flex-shrink-0 text-amber-600" aria-hidden="true" />
                <span class="text-sm text-amber-900">
                    <span class="font-semibold">Deadline input: {{ $daysLeft }} hari lagi</span>
                    <span class="text-amber-700"> · {{ $mp['deadline_date'] }}
                        @if($emptyUnits->isNotEmpty())
                            · {{ $emptyUnits->count() }} unit belum isi hari ini
                        @endif
                    </span>
                </span>
            </div>
            @if($emptyUnits->isNotEmpty())
                <a href="{{ \App\Filament\Admin\Pages\MonitoringPengisian::getUrl() }}"
                   class="flex flex-shrink-0 items-center gap-1.5 text-xs font-medium text-amber-700 hover:text-amber-900">
                    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" aria-hidden="true" />
                    Kirim Reminder WA →
                </a>
            @endif
        </div>
    @endif

    @if($total > 0)
        <a href="#perlu-tindakan" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-red-700 hover:text-red-900">
            <x-heroicon-m-arrow-down class="h-4 w-4" aria-hidden="true" />
            {{ $total }} hal perlu tindakan, lihat di bawah grafik
        </a>
    @endif

    {{-- Kartu angka ringkas. Hanya membaca data, tidak mengubah apa pun. --}}
    @php
        $hs = $this->homeStats;
        $fmtPct = fn (?float $v) => $v === null ? '-' : number_format($v, 1, ',', '.');
        $pctDelta = ($hs['achieved_pct'] !== null && $hs['prev_achieved_pct'] !== null) ? $hs['achieved_pct'] - $hs['prev_achieved_pct'] : null;
        $statCards = [
            [
                'label' => 'Unit sudah mengisi',
                'value' => $hs['units_total'] > 0 ? (string) $hs['units_filled'] : '-',
                'unit'  => $hs['units_total'] > 0 ? 'dari '.$hs['units_total'].' unit' : '',
                'bar'   => $hs['units_total'] > 0 ? round($hs['units_filled'] / $hs['units_total'] * 100) : null,
                'meta'  => $hs['units_total'] > 0 ? ($hs['units_total'] - $hs['units_filled']).' unit belum mengisi hari ini' : 'Belum ada unit dengan indikator',
                'tone'  => 'text-gray-600',
            ],
            [
                'label' => 'Indikator tercapai',
                'value' => $fmtPct($hs['achieved_pct']),
                'unit'  => $hs['achieved_pct'] !== null ? '%' : '',
                'bar'   => null,
                'meta'  => $pctDelta === null
                    ? 'Belum bisa dibandingkan dengan '.$hs['prev_month']
                    : ($pctDelta < 0 ? 'Turun dari ' : ($pctDelta > 0 ? 'Naik dari ' : 'Sama dengan ')).$fmtPct($hs['prev_achieved_pct']).'% pada '.$hs['prev_month'],
                'tone'  => $pctDelta !== null && $pctDelta < 0 ? 'text-danger-700' : 'text-gray-600',
            ],
            [
                'label' => 'Menunggu validasi',
                'value' => (string) $hs['pending_validation'],
                'unit'  => 'periode',
                'bar'   => null,
                'meta'  => $hs['pending_validation_old'] > 0 ? $hs['pending_validation_old'].' menunggu lebih dari 2 hari' : 'Tidak ada yang tertahan lama',
                'tone'  => $hs['pending_validation_old'] > 0 ? 'text-warning-700' : 'text-gray-600',
            ],
            [
                'label' => 'Pesan WA gagal',
                'value' => (string) $hs['wa_failed'],
                'unit'  => '24 jam terakhir',
                'bar'   => null,
                'meta'  => $hs['wa_failed'] > 0 ? 'Perlu dicek nomornya' : 'Semua pesan terkirim',
                'tone'  => $hs['wa_failed'] > 0 ? 'text-danger-700' : 'text-gray-600',
            ],
        ];
    @endphp
    <section class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan hari ini">
        @foreach($statCards as $card)
            <div class="rounded-2xl border border-gray-200 bg-white p-4">
                <p class="text-sm text-gray-600">{{ $card['label'] }}</p>
                <p class="mt-1 flex items-baseline gap-1.5 tabular-nums">
                    <span class="text-3xl font-bold leading-none text-gray-950">{{ $card['value'] }}</span>
                    @if($card['unit'] !== '')
                        <span class="text-sm text-gray-500">{{ $card['unit'] }}</span>
                    @endif
                </p>
                @if($card['bar'] !== null)
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                        <div class="h-full rounded-full bg-success-600" style="width: {{ $card['bar'] }}%"></div>
                    </div>
                @endif
                <p class="mt-2 text-xs {{ $card['tone'] }}">{{ $card['meta'] }}</p>
            </div>
        @endforeach
    </section>

    <section class="mb-5" aria-labelledby="laporan-cepat-heading">
        <div class="mb-2">
            <h2 id="laporan-cepat-heading" class="text-base font-semibold tracking-tight text-gray-950">Laporan mutu</h2>
            <p class="mt-0.5 text-sm text-gray-600">Buka capaian periode terakhir yang sudah divalidasi.</p>
        </div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                [\App\Filament\Admin\Pages\LaporanRS\LaporanInm::getUrl(), 'Nasional (INM)', 'Indikator mutu nasional', 'heroicon-m-globe-asia-australia'],
                [\App\Filament\Admin\Pages\LaporanRS\LaporanImpRs::getUrl(), 'Prioritas RS (IMP-RS)', 'Prioritas tingkat rumah sakit', 'heroicon-m-building-office-2'],
                [\App\Filament\Admin\Pages\LaporanRS\LaporanImpUnit::getUrl(), 'Prioritas Unit (IMP-Unit)', 'Prioritas di unit kerja', 'heroicon-m-rectangle-group'],
                [\App\Filament\Admin\Pages\LaporanUnit::getUrl(), 'Laporan Unit', 'Pilih unit untuk melihat rincian', 'heroicon-m-presentation-chart-bar'],
            ] as [$url, $label, $description, $icon])
                <a href="{{ $url }}" class="flex min-h-[4.5rem] items-center gap-3 rounded-lg border border-gray-200 bg-white px-3.5 py-3 transition-colors hover:border-amber-300 hover:bg-amber-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-700">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-amber-50 text-amber-800">
                        <x-filament::icon :icon="$icon" class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold leading-5 text-gray-900">{{ $label }}</span>
                        <span class="mt-0.5 block text-xs leading-4 text-gray-600">{{ $description }}</span>
                    </span>
                    <x-heroicon-m-arrow-right class="h-4 w-4 shrink-0 text-gray-400" aria-hidden="true" />
                </a>
            @endforeach
        </div>
    </section>

    {{-- Tren indikator tercapai, 6 bulan penuh terakhir. Bulan tanpa data tidak digambar sebagai 0. --}}
    @php
        $trend = collect($this->achievementTrend)->values();
        $trendData = $trend->filter(fn ($r) => $r['pct'] !== null);
        $tx = fn (int $i) => round(56 + $i * (824 / max(1, $trend->count() - 1)), 1);
        $ty = fn (float $p) => round(200 - ($p / 100) * 180, 1);
        $trendPts = $trend->map(fn ($r, $i) => $r['pct'] === null ? null : ['x' => $tx($i), 'y' => $ty($r['pct']), 'r' => $r])->filter()->values();
        $trendLabel = $trend->map(fn ($r) => $r['month'].' '.($r['pct'] !== null ? number_format($r['pct'], 1, ',', '.').' persen' : 'belum ada data'))->implode(', ');
    @endphp
    <section class="mb-5 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="tren-tercapai-heading">
        <h2 id="tren-tercapai-heading" class="text-base font-semibold text-gray-950">Tren indikator tercapai</h2>
        <p class="mt-0.5 text-sm text-gray-600">Persentase indikator yang mencapai target, per bulan. Bulan tanpa data tidak digambar sebagai 0.</p>
        @if($trendData->count() >= 2)
            <svg viewBox="0 0 900 230" class="mt-3 block w-full text-primary-700" role="img" aria-label="Grafik garis indikator tercapai: {{ $trendLabel }}">
                <g stroke="#e5e7eb" stroke-width="1">
                    @foreach([0, 25, 50, 75, 100] as $gl)
                        <line x1="56" y1="{{ $ty($gl) }}" x2="880" y2="{{ $ty($gl) }}"/>
                    @endforeach
                </g>
                <g font-size="12" fill="#6b7280">
                    @foreach([0, 25, 50, 75, 100] as $gl)
                        <text x="44" y="{{ $ty($gl) + 4 }}" text-anchor="end">{{ $gl }}%</text>
                    @endforeach
                    @foreach($trend as $i => $r)
                        <text x="{{ $tx($i) }}" y="224" text-anchor="middle">{{ $r['label'] }}</text>
                    @endforeach
                </g>
                <polyline points="{{ $trendPts->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ') }}" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                @foreach($trendPts as $p)
                    <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="4" fill="#fff" stroke="currentColor" stroke-width="2.5"/>
                    <text x="{{ $p['x'] }}" y="{{ $p['y'] - 12 }}" text-anchor="middle" font-size="12" font-weight="600" fill="#111827">{{ number_format($p['r']['pct'], 1, ',', '.') }}</text>
                @endforeach
            </svg>
        @else
            <p class="mt-4 rounded-lg bg-gray-50 px-4 py-6 text-center text-sm text-gray-500">Belum cukup data untuk menggambar tren. Grafik muncul setelah minimal dua bulan punya capaian.</p>
        @endif
    </section>

    {{-- Grafik utama: status indikator dan pengisian hari ini. Angka sama dengan sebelumnya, tanpa query tambahan. --}}
    <div class="mb-5 grid grid-cols-1 gap-4 lg:grid-cols-5">

        <div class="lg:col-span-2">
            @php
                $summary = $this->indicatorSummary;
                $sumTotal = array_sum($summary);
                $endOk = $sumTotal > 0 ? $summary['tercapai'] / $sumTotal * 100 : 0;
                $endBad = $sumTotal > 0 ? $endOk + $summary['tidakTercapai'] / $sumTotal * 100 : 0;
            @endphp

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold text-gray-900">Status indikator</span>
                <span class="text-xs text-gray-500">{{ $mp['year_month'] }}</span>
            </div>

            <div class="mb-4 flex flex-wrap items-center justify-center gap-6 rounded-lg border border-gray-100 bg-white p-5" aria-live="polite" aria-atomic="true">
                <div class="relative h-44 w-44 shrink-0 rounded-full"
                     role="img"
                     aria-label="Tercapai {{ $summary['tercapai'] }}, tidak tercapai {{ $summary['tidakTercapai'] }}, belum ada data {{ $summary['belumAda'] }}"
                     style="background: {{ $sumTotal > 0 ? "conic-gradient(#16a34a 0 {$endOk}%, #dc2626 {$endOk}% {$endBad}%, #d1d5db {$endBad}% 100%)" : '#f3f4f6' }}">
                    <div class="absolute inset-6 flex flex-col items-center justify-center rounded-full bg-white">
                        <span class="text-3xl font-semibold leading-none tabular-nums text-gray-900">{{ $sumTotal > 0 ? $sumTotal : '-' }}</span>
                        <span class="mt-1 text-center text-[11px] text-gray-500">indikator unit</span>
                    </div>
                </div>
                <dl class="space-y-2 text-sm">
                    @foreach([['#16a34a', 'Tercapai', $summary['tercapai']], ['#dc2626', 'Tidak Tercapai', $summary['tidakTercapai']], ['#d1d5db', 'Belum Ada Data', $summary['belumAda']]] as [$color, $label, $count])
                        <div class="flex items-center gap-2">
                            <span class="h-3 w-3 rounded-sm" style="background: {{ $color }}"></span>
                            <dt class="w-32 text-gray-600">{{ $label }}</dt>
                            <dd class="text-lg font-semibold tabular-nums text-gray-900">{{ $count }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <div class="mb-2">
                <span class="text-sm font-medium text-gray-800">Bulan ini</span>
            </div>

            <div class="rounded-lg border border-gray-100 bg-white p-3">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs text-gray-500">Hari ke-</span>
                    <span class="text-lg font-medium tabular-nums">
                        {{ $mp['day'] }}<span class="text-xs font-normal text-gray-500">/{{ $mp['total_days'] }}</span>
                    </span>
                </div>
                <div class="mb-1.5 h-2 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-orange-500" style="width: {{ $mp['progress_pct'] }}%"></div>
                </div>
                <div class="text-xs text-gray-500">Deadline pengisian {{ $mp['deadline_month'] }}: {{ $mp['deadline_date'] }}</div>
            </div>
        </div>

        <div class="lg:col-span-3">
            @php
                // Yang belum isi tampil paling atas.
                $rank = ['empty' => 0, 'partial' => 1, 'complete' => 2, 'no_data' => 3];
                $units = collect($this->todayUnitStatus)->sortBy(fn ($u) => $rank[$u['status']])->values();
                $emptyCount = $units->where('status', 'empty')->count();
            @endphp
            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold text-gray-900">Pengisian hari ini</span>
                @if($emptyCount > 0)
                    <span class="text-xs text-gray-500">{{ $emptyCount }} unit belum isi</span>
                @else
                    <span class="text-xs font-medium text-green-700">Semua unit sudah isi</span>
                @endif
            </div>

            <div class="rounded-lg border border-gray-100 bg-white p-4">
                <ul class="grid max-h-[26rem] grid-cols-1 gap-x-6 gap-y-3 overflow-y-auto sm:grid-cols-2">
                    @foreach($units as $unit)
                        @php
                            [$barColor, $textColor, $statusLabel] = match($unit['status']) {
                                'complete' => ['#16a34a', 'text-green-700', 'lengkap'],
                                'partial' => ['#d97706', 'text-amber-700', 'sebagian'],
                                'empty' => ['#dc2626', 'text-red-700', 'belum'],
                                default => ['#d1d5db', 'text-gray-500', 'tidak ada data'],
                            };
                            $width = $unit['total'] > 0 ? $unit['filled'] / $unit['total'] * 100 : 0;
                        @endphp
                        <li>
                            <div class="mb-1 flex items-baseline justify-between gap-2 text-xs">
                                <span class="truncate font-medium text-gray-800" title="{{ $unit['name'] }}">{{ $unit['name'] }}</span>
                                <span class="shrink-0 tabular-nums {{ $textColor }}">{{ $unit['total'] > 0 ? $unit['filled'].'/'.$unit['total'].' ' : '' }}{{ $statusLabel }}</span>
                            </div>
                            {{-- Rel merah muda menandai unit yang belum mengisi sama sekali. --}}
                            <div class="h-2.5 overflow-hidden rounded-full {{ $unit['status'] === 'empty' ? 'bg-red-100' : 'bg-gray-100' }}">
                                <div class="h-full rounded-full" style="width: {{ $width }}%; background: {{ $barColor }}"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    {{-- Triage Section --}}
    <div id="perlu-tindakan" class="scroll-mt-20">
        <div class="mb-2 flex items-center gap-2">
            <span class="text-sm font-medium text-gray-800">Ada yang butuh tindakan kamu</span>
            @if($total > 0)
                <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">{{ $total }}</span>
            @endif
        </div>

        @if($total === 0)
            <div class="rounded-lg border border-gray-100 bg-white px-4 py-8 text-center text-sm text-gray-400">
                Tidak ada item yang butuh tindakan saat ini.
            </div>
        @else
            <div class="space-y-2" aria-live="polite" aria-label="Daftar triage">

                {{-- SEGERA group --}}
                @if($segera->isNotEmpty())
                    <div class="overflow-hidden rounded-lg border border-red-100">
                        {{-- Header --}}
                        <div class="flex items-center gap-2 bg-red-50 px-4 py-2">
                            <span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-red-700">Segera</span>
                            <span class="rounded-full bg-red-100 px-1.5 py-0.5 text-[10px] font-medium text-red-700">{{ $segera->count() }}</span>
                        </div>
                        {{-- Items: max 5, rest collapsed --}}
                        @foreach($segera->take(5) as $item)
                            @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                        @endforeach
                        @if($segera->count() > 5)
                            <div x-data="{ open: false }">
                                <button @click="open = !open"
                                    class="w-full px-4 py-2 text-left text-xs font-medium text-red-600 hover:bg-red-50"
                                    x-text="open ? 'Sembunyikan' : '+ {{ $segera->count() - 5 }} item lainnya'">
                                </button>
                                <div x-show="open" x-collapse>
                                    @foreach($segera->slice(5) as $item)
                                        @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- HARI INI group — collapsed by default --}}
                @if($hariIni->isNotEmpty())
                    <div x-data="{ open: false }" class="overflow-hidden rounded-lg border border-amber-100">
                        <button @click="open = !open"
                            :aria-expanded="open.toString()"
                            class="flex w-full items-center gap-2 bg-amber-50 px-4 py-2 text-left hover:bg-amber-100 transition-colors duration-100">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-amber-700">Hari ini</span>
                            <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">{{ $hariIni->count() }}</span>
                            <x-heroicon-m-chevron-right class="ml-auto h-3 w-3 text-amber-500 transition-transform duration-100" x-bind:class="open ? 'rotate-90' : ''" aria-hidden="true" />
                        </button>
                        <div x-show="open" x-collapse>
                            @foreach($hariIni->take(5) as $item)
                                @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                            @endforeach
                            @if($hariIni->count() > 5)
                                <div x-data="{ openMore: false }">
                                    <button @click="openMore = !openMore"
                                        class="w-full px-4 py-2 text-left text-xs font-medium text-amber-600 hover:bg-amber-50"
                                        x-text="openMore ? 'Sembunyikan' : '+ {{ $hariIni->count() - 5 }} item lainnya'">
                                    </button>
                                    <div x-show="openMore" x-collapse>
                                        @foreach($hariIni->slice(5) as $item)
                                            @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- LAINNYA group — collapsed by default --}}
                @if($lainnya->isNotEmpty())
                    <div x-data="{ open: false }" class="overflow-hidden rounded-lg border border-gray-100">
                        <button @click="open = !open"
                            :aria-expanded="open.toString()"
                            class="flex w-full items-center gap-2 bg-gray-50 px-4 py-2 text-left hover:bg-gray-100 transition-colors duration-100">
                            <span class="h-1.5 w-1.5 rounded-full bg-gray-400"></span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Lainnya</span>
                            <span class="rounded-full bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-500">{{ $lainnya->count() }}</span>
                            <x-heroicon-m-chevron-right class="ml-auto h-3 w-3 text-gray-400 transition-transform duration-100" x-bind:class="open ? 'rotate-90' : ''" aria-hidden="true" />
                        </button>
                        <div x-show="open" x-collapse>
                            @foreach($lainnya->take(5) as $item)
                                @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                            @endforeach
                            @if($lainnya->count() > 5)
                                <div x-data="{ openMore: false }">
                                    <button @click="openMore = !openMore"
                                        class="w-full px-4 py-2 text-left text-xs font-medium text-gray-500 hover:bg-gray-50"
                                        x-text="openMore ? 'Sembunyikan' : '+ {{ $lainnya->count() - 5 }} item lainnya'">
                                    </button>
                                    <div x-show="openMore" x-collapse>
                                        @foreach($lainnya->slice(5) as $item)
                                            @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

            </div>
        @endif
    </div>


    @endunless

</x-filament-panels::page>
