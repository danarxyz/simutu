@php
    $user      = auth()->user();
    $isManager = $user->hasRole('penanggungjawab_unit');
    $state     = $this->getHeroState();

    $heroConfig = match($state) {
        'good' => [
            'wrap'   => 'bg-emerald-50 border-emerald-200',
            'icon'   => 'heroicon-s-check-circle',
            'iconBg' => 'bg-emerald-100 text-emerald-700',
            'title'  => 'Data hari ini sudah lengkap',
            'sub'    => "Semua {$todayTotal} indikator sudah tercatat hari ini.",
            'tCl'    => 'text-emerald-900',
            'sCl'    => 'text-emerald-700',
            'dateCl' => 'text-emerald-600',
            'btnType'=> 'done',
            'btnIco' => 'heroicon-s-check-circle',
            'btnTxt' => 'Selesai untuk hari ini',
        ],
        'warn' => [
            'wrap'   => 'bg-amber-50 border-amber-200',
            'icon'   => 'heroicon-s-pencil-square',
            'iconBg' => 'bg-amber-100 text-amber-700',
            'title'  => $todayStatus === 'partial' ? 'Data hari ini belum lengkap' : 'Hari ini belum diisi',
            'sub'    => $todayStatus === 'partial'
                ? ($todayTotal - $todayFilled) . " dari {$todayTotal} indikator belum tercatat."
                : "Ada {$todayTotal} indikator yang menunggu data hari ini.",
            'tCl'    => 'text-amber-900',
            'sCl'    => 'text-amber-700',
            'dateCl' => 'text-amber-600',
            'btnType'=> 'link',
            'btn'    => 'bg-primary-600 hover:bg-primary-700',
            'btnIco' => 'heroicon-s-pencil-square',
            'btnTxt' => 'Isi data sekarang',
            'btnUrl' => url('/unit/input-harian'),
        ],
        'urgent' => [
            'wrap'   => 'bg-red-50 border-red-200',
            'icon'   => 'heroicon-s-clock',
            'iconBg' => 'bg-red-100 text-red-700',
            'title'  => 'Grace period hampir habis, ' . ($graceHint['label'] ?? ''),
            'sub'    => 'Data ' . ($graceHint['prevMonthName'] ?? '') . ' terisi '
                . ($graceHint['filledDays'] ?? 0) . ' dari ' . ($graceHint['totalDays'] ?? 0)
                . ' hari. Segera lengkapi sebelum periode dikunci otomatis.',
            'tCl'    => 'text-red-900',
            'sCl'    => 'text-red-700',
            'dateCl' => 'text-red-600',
            'btnType'=> 'link',
            'btn'    => 'bg-primary-600 hover:bg-primary-700',
            'btnIco' => 'heroicon-s-clock',
            'btnTxt' => 'Lengkapi data bulan lalu',
            'btnUrl' => url('/unit/input-harian?month=' . now()->subMonth()->format('Y-m')),
        ],
        'no_mapping' => [
            'wrap'   => 'bg-gray-50 border-gray-200',
            'icon'   => 'heroicon-s-exclamation-triangle',
            'iconBg' => 'bg-gray-100 text-gray-500',
            'title'  => 'Belum ada indikator yang dipetakan',
            'sub'    => 'Unit ini belum memiliki indikator aktif. Hubungi admin untuk melakukan pemetaan.',
            'tCl'    => 'text-gray-800',
            'sCl'    => 'text-gray-500',
            'dateCl' => 'text-gray-400',
            'btnType'=> 'none',
        ],
        'period_missing' => [
            'wrap'   => 'bg-amber-50 border-amber-200',
            'icon'   => 'heroicon-s-calendar-days',
            'iconBg' => 'bg-amber-100 text-amber-700',
            'title'  => 'Periode pengisian belum tersedia',
            'sub'    => 'Periode bulan ini belum disiapkan. Hubungi admin agar periode dibuat sebelum data diinput.',
            'tCl'    => 'text-amber-900',
            'sCl'    => 'text-amber-700',
            'dateCl' => 'text-amber-600',
            'btnType'=> 'none',
        ],
        default => [ // locked
            'wrap'   => 'bg-gray-50 border-gray-200',
            'icon'   => 'heroicon-s-lock-closed',
            'iconBg' => 'bg-gray-100 text-gray-600',
            'title'  => 'Periode ini terkunci',
            'sub'    => ($periodLockedAt
                ? "Dikunci sejak {$periodLockedAt}."
                : 'Periode ini belum dibuka atau sudah dikunci.')
                . ($pendingRequestId && $pendingRequestAge
                    ? " Pengajuan dikirim {$pendingRequestAge} · Belum direspons admin."
                    : ($periodLockedAt ? ' Ajukan permintaan ke admin untuk membuka kembali.' : '')),
            'tCl'    => 'text-gray-800',
            'sCl'    => 'text-gray-500',
            'dateCl' => 'text-gray-400',
            'btnType'=> 'link',
            'btn'    => 'bg-gray-500 hover:bg-gray-600',
            'btnIco' => $pendingRequestId ? 'heroicon-s-clock' : 'heroicon-s-lock-open',
            'btnTxt' => $pendingRequestId ? 'Lihat status pengajuan' : 'Ajukan buka periode',
            'btnUrl' => $pendingRequestId
                ? url('/unit/revision-requests')
                : url('/unit/revision-requests/create' . ($periodId ? "?period_id={$periodId}" : '')),
        ],
    };

    $heroBadge = match($state) {
        'good'           => 'Lengkap',
        'warn'           => $todayStatus === 'partial' ? 'Belum lengkap' : 'Belum diisi',
        'urgent'         => 'Segera lengkapi',
        'no_mapping'     => 'Belum dipetakan',
        'period_missing' => 'Periode belum ada',
        default          => 'Periode terkunci',
    };
    $showTodayCount = in_array($state, ['good', 'warn', 'urgent'], true) && $todayTotal > 0;
    $todayPercent   = $showTodayCount ? (int) round(($todayFilled / $todayTotal) * 100) : 0;

    // Daftar "Perlu diisi hari ini": hanya saat periode terbuka dan masih ada yang kosong.
    $pendingToday     = collect($todayPendingRows)->take(5);
    $pendingTodayMore = max(0, count($todayPendingRows) - 5);
    $showPendingToday = in_array($state, ['warn', 'urgent'], true) && $pendingToday->isNotEmpty();

    // Tren indikator tercapai, 5 bulan terakhir (hanya titik yang punya data digambar).
    $trendAll    = collect($trendRows)->values();
    $trendData   = $trendAll->filter(fn ($r) => $r['pct'] !== null);
    $trendLast   = $trendData->last();
    $trendCoords = [];
    foreach ($trendAll as $idx => $r) {
        if ($r['pct'] === null) {
            continue;
        }
        $trendCoords[] = ['x' => round(8 + $idx * 74.25, 2), 'y' => round(35 - ($r['pct'] / 100) * 30, 2)];
    }
    $trendPoints = collect($trendCoords)->map(fn ($c) => $c['x'].','.$c['y'])->implode(' ');
    $trendLabel  = $trendAll->map(fn ($r) => $r['month'].' '.($r['pct'] !== null ? number_format($r['pct'], 1, ',', '.').' persen' : 'belum ada data'))->implode(', ');

    $progressPercent = $totalActiveDays > 0 ? round(($filledDays / $totalActiveDays) * 100) : 0;
    $progressColor   = match(true) {
        $progressPercent >= 80 => 'bg-emerald-400',
        $progressPercent >= 50 => 'bg-amber-400',
        default                => 'bg-red-400',
    };
    $filledNumColor  = match(true) {
        $progressPercent >= 80 => 'text-emerald-600 font-semibold',
        $progressPercent >= 50 => 'text-amber-500 font-semibold',
        default                => 'text-red-500 font-semibold',
    };

    // Satu daftar triase gabungan (indikator, PDSA, ATL, TTD) menggantikan kartu-kartu
    // terpisah yang setara bobot visual — DESIGN.md prinsip #1: dashboard adalah halaman
    // keputusan, jadi satu titik fokus untuk "apa yang perlu ditindaklanjuti sekarang".
    if ($isManager) {
        $triageItems = collect();

        foreach ($indicatorRows as $ind) {
            if ($ind['dot'] === 'low') {
                $triageItems->push(['tier' => 'urgent', 'group' => 'indikator', 'label' => $ind['name'], 'meta' => ($ind['capaian'] !== null ? round($ind['capaian'], 1) . '% · di bawah target' : 'di bawah target'), 'url' => url('/unit/laporan-unit')]);
            } elseif ($ind['dot'] === 'warn') {
                $triageItems->push(['tier' => 'attention', 'group' => 'indikator', 'label' => $ind['name'], 'meta' => 'mendekati batas target', 'url' => url('/unit/laporan-unit')]);
            }
        }
        foreach ($pdsaRows as $pdsa) {
            if ($pdsa['status'] === 'returned') {
                $triageItems->push(['tier' => 'urgent', 'group' => 'PDSA', 'label' => "PDSA: {$pdsa['name']}", 'meta' => 'ada masukan, perlu direvisi', 'url' => url('/unit/pdsa-records')]);
            } elseif ($pdsa['status'] !== 'submitted') {
                $triageItems->push(['tier' => 'attention', 'group' => 'PDSA', 'label' => "PDSA: {$pdsa['name']}", 'meta' => 'perlu diisi', 'url' => url('/unit/pdsa-records')]);
            }
        }
        foreach ($atlRows as $atl) {
            if ($atl['status'] === 'returned') {
                $triageItems->push(['tier' => 'urgent', 'group' => 'ATL', 'label' => "ATL: {$atl['name']}", 'meta' => 'ada masukan, perlu direvisi', 'url' => url('/unit/atl-records')]);
            } else {
                $triageItems->push(['tier' => 'attention', 'group' => 'ATL', 'label' => "ATL: {$atl['name']}", 'meta' => 'perlu diisi', 'url' => url('/unit/atl-records')]);
            }
        }
        if ($ttdPendingCount > 0) {
            $triageItems->push(['tier' => 'attention', 'group' => 'dokumen TTD', 'label' => "{$ttdPendingCount} dokumen menunggu tanda tangan", 'meta' => 'tap untuk buka antrian TTD', 'url' => url('/unit/antrian-ttd')]);
        }

        $tierOrder = ['urgent' => 0, 'attention' => 1];
        $triageAllItems = $triageItems->sortBy(fn ($i) => $tierOrder[$i['tier']])->values();
        $triageItems = $triageAllItems->take(6);
        $visibleByGroup = $triageItems->countBy(fn ($item) => $item['group'].'|'.$item['url']);
        $triageOverflowGroups = $triageAllItems
            ->groupBy(fn ($item) => $item['group'].'|'.$item['url'])
            ->map(function ($items, $key) use ($visibleByGroup) {
                return [
                    'count' => $items->count() - (int) $visibleByGroup->get($key, 0),
                    'group' => $items->first()['group'],
                    'url' => $items->first()['url'],
                ];
            })
            ->filter(fn ($group) => $group['count'] > 0)
            ->values();
    }
@endphp

<section class="space-y-3" aria-label="Status pengisian hari ini">

    @if($isManager)
        {{-- ══════════════════════════════════════════════════════════════
             MANAGER LAYOUT — 2 kolom desktop, stack mobile
        ══════════════════════════════════════════════════════════════ --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            {{-- Kolom kiri: hero + stat boxes + indikator + PDSA --}}
            <div class="space-y-3">

                {{-- Hero Card --}}
                <div class="rounded-3xl border border-gray-200 bg-white p-5" role="status" aria-live="polite" aria-atomic="true">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xs text-gray-500">{{ now()->translatedFormat('l, d F Y') }}</p>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $heroConfig['iconBg'] }}">
                            @svg($heroConfig['icon'], 'w-3.5 h-3.5', ['aria-hidden' => 'true']) {{ $heroBadge }}
                        </span>
                    </div>
                    @if($showTodayCount)
                        <p class="mt-3 flex items-baseline gap-1.5 tabular-nums">
                            <span class="text-3xl font-bold text-gray-900">{{ $todayFilled }}</span>
                            <span class="text-sm text-gray-500">dari {{ $todayTotal }} indikator terisi hari ini</span>
                        </p>
                        <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                            <div class="h-full rounded-full bg-emerald-600 transition-[width] duration-300" style="width: {{ $todayPercent }}%"></div>
                        </div>
                    @endif
                    <p class="{{ $showTodayCount ? 'mt-3' : 'mt-3 text-base' }} font-semibold leading-snug text-gray-900">{{ $heroConfig['title'] }}</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-500">{{ $heroConfig['sub'] }}</p>
                        @if($periodOpen && $periodDeadlineLabel)
                            <p class="mt-2 text-xs text-gray-500">
                                @svg('heroicon-s-calendar', 'w-3 h-3 inline -mt-0.5 mr-0.5', ['aria-hidden' => 'true'])
                                Deadline pengisian {{ now()->translatedFormat('F Y') }}: {{ $periodDeadlineLabel }}
                            </p>
                        @endif
                    @if(($heroConfig['btnType'] ?? '') === 'link')
                        <a href="{{ $heroConfig['btnUrl'] }}" wire:navigate
                           class="mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl px-4 text-base font-semibold text-white transition {{ $heroConfig['btn'] }}">
                            @svg($heroConfig['btnIco'], 'w-5 h-5 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                        </a>
                    @elseif(($heroConfig['btnType'] ?? '') === 'done')
                        <p class="mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-50 px-4 text-base font-semibold text-emerald-700">
                            @svg($heroConfig['btnIco'], 'w-5 h-5 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                        </p>
                        <p class="mt-2 text-center text-xs text-gray-500">Kembali besok untuk melanjutkan.</p>
                    @endif
                </div>

                {{-- End-of-month soft warning --}}
                @if(!empty($graceHint) && !($graceHint['urgent'] ?? false) && ($graceHint['type'] ?? '') === 'endofmonth')
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 flex items-start gap-3">
                        @svg('heroicon-s-calendar-days', 'w-4 h-4 text-amber-500 shrink-0 mt-0.5', ['aria-hidden' => 'true'])
                        <div>
                            <p class="text-xs font-semibold text-amber-800">{{ $graceHint['label'] }}</p>
                            <p class="text-xs text-amber-700 mt-0.5">{{ $graceHint['unfilledDays'] }} hari belum terisi di bulan ini.</p>
                        </div>
                    </div>
                @endif

                @if($showPendingToday)
                <section class="space-y-2" aria-labelledby="perlu-diisi-judul">
                    <div class="flex items-center justify-between">
                        <h2 id="perlu-diisi-judul" class="text-base font-semibold text-gray-900">Perlu diisi hari ini</h2>
                        @if($pendingTodayMore > 0)
                            <a href="{{ url('/unit/input-harian') }}" wire:navigate class="text-xs font-semibold text-primary-700 hover:text-primary-800">Lihat semua ({{ count($todayPendingRows) }})</a>
                        @endif
                    </div>
                    <ul class="space-y-2">
                        @foreach($pendingToday as $pendingRow)
                            <li>
                                <a href="{{ url('/unit/input-harian') }}" wire:navigate
                                   class="flex min-h-14 items-center gap-3 rounded-2xl border border-gray-200 bg-white px-4 py-2.5 transition hover:bg-gray-50">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700">
                                        @svg('heroicon-o-clock', 'w-5 h-5', ['aria-hidden' => 'true'])
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold text-gray-900">{{ $pendingRow['name'] }}</span>
                                        <span class="block text-xs text-warning-700">Belum diisi hari ini</span>
                                    </span>
                                    @svg('heroicon-s-chevron-right', 'w-4 h-4 shrink-0 text-gray-400', ['aria-hidden' => 'true'])
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
                @endif

                {{-- Perlu Tindak Lanjut — satu daftar triase gabungan, titik fokus utama dashboard --}}
                <div class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
                    <p class="px-4 pt-3 pb-2 text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Perlu Tindak Lanjut</p>
                    @forelse($triageItems as $item)
                        <a href="{{ $item['url'] }}" wire:navigate
                           class="flex items-center gap-2.5 px-4 py-2.5 {{ $item['tier'] === 'urgent' ? 'triage-urgent' : 'triage-attention' }}">
                            <span class="text-xs text-gray-800 flex-1 truncate">{{ $item['label'] }}</span>
                            <span class="text-[11px] {{ $item['tier'] === 'urgent' ? 'text-danger-600' : 'text-warning-700' }} shrink-0">{{ $item['meta'] }}</span>
                        </a>
                    @empty
                        <div class="flex items-center gap-2.5 px-4 py-4 triage-normal">
                            @svg('heroicon-s-check-circle', 'w-4 h-4 text-emerald-500 shrink-0', ['aria-hidden' => 'true'])
                            <span class="text-xs text-gray-500">Semua terkendali, tidak ada yang perlu ditindaklanjuti sekarang.</span>
                        </div>
                    @endforelse
                    @foreach($triageOverflowGroups as $overflowGroup)
                        <a href="{{ $overflowGroup['url'] }}" wire:navigate class="block border-t border-gray-100 px-4 py-2 text-xs font-medium text-primary-600 hover:bg-gray-50 hover:text-primary-700">
                            Lihat {{ $overflowGroup['count'] }} {{ $overflowGroup['group'] }} lainnya
                        </a>
                    @endforeach
                </div>

                {{-- Ringkasan (referensi, bukan aksi — bobot visual lebih rendah dari daftar di atas) --}}
                <div class="grid grid-cols-2 gap-2">
                    <div class="rounded-2xl border border-gray-200 bg-white px-3 py-3">
                        <p class="text-[20px] font-semibold tabular-nums {{ $state === 'no_mapping' ? 'text-gray-400' : ($kelengkapanPersen >= 80 ? 'text-emerald-600' : ($kelengkapanPersen >= 50 ? 'text-amber-500' : 'text-red-500')) }}">
                            {{ $state === 'no_mapping' ? '-' : $kelengkapanPersen.'%' }}
                        </p>
                        <p class="text-[10px] text-gray-500 mt-1 leading-tight">Kelengkapan unit bulan ini</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white px-3 py-3">
                        <p class="text-[20px] font-semibold {{ $indikatorBawahTarget > 0 ? 'text-red-500' : 'text-emerald-600' }}">
                            {{ $indikatorBawahTarget }}
                        </p>
                        <p class="text-[10px] text-gray-500 mt-1 leading-tight">Indikator di bawah target</p>
                    </div>
                </div>

                {{-- Status indikator (referensi lengkap) --}}
                <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Status Indikator</p>
                        <a href="{{ url('/unit/laporan-unit') }}" wire:navigate
                           class="text-[11px] text-blue-600 hover:text-blue-800 transition">Lihat laporan →</a>
                    </div>
                    @forelse($indicatorRows as $ind)
                        @php
                            $dotCl = match($ind['dot']) { 'ok' => 'bg-emerald-500', 'low' => 'bg-red-500', 'warn' => 'bg-amber-400', default => 'bg-gray-300' };
                            $valCl = match($ind['dot']) { 'ok' => 'text-emerald-600', 'low' => 'text-red-500', 'warn' => 'text-amber-500', default => 'text-gray-400' };
                        @endphp
                        <div class="flex items-center gap-2.5 py-2 border-b border-gray-50 last:border-b-0">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $dotCl }}"></span>
                            <span class="text-xs text-gray-700 flex-1 truncate">{{ $ind['name'] }}</span>
                            <span class="text-xs font-semibold {{ $valCl }}">{{ $ind['capaian'] !== null ? round($ind['capaian'], 1) . '%' : '-' }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400 py-2">Belum ada data indikator bulan ini.</p>
                    @endforelse
                </div>

            </div>{{-- /kolom kiri --}}

            {{-- Kolom kanan --}}
            <div class="space-y-3">
                <div class="rounded-2xl border border-gray-200 bg-white px-4 py-4">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm font-semibold text-gray-800 capitalize">{{ $monthLabel }}</p>
                        <div>
                            <span class="{{ $filledNumColor }}">{{ $filledDays }}</span>
                            <span class="text-xs text-gray-400">/ {{ $totalActiveDays }} hari</span>
                        </div>
                    </div>
                    <div class="h-1 w-full rounded-full bg-gray-100 overflow-hidden mb-3">
                        <div class="h-full rounded-full transition-all duration-500 {{ $progressColor }}" style="width: {{ $progressPercent }}%"></div>
                    </div>
                    <div class="flex items-center gap-x-4 mb-3 pb-3 border-b border-gray-100">
                        <span class="flex items-center gap-1.5 text-[11px] text-gray-500">
                            <span class="w-2.5 h-2.5 rounded-sm bg-emerald-400 inline-block"></span> Lengkap
                        </span>
                        <span class="flex items-center gap-1.5 text-[11px] text-gray-500">
                            <span class="w-2.5 h-2.5 rounded-sm bg-amber-400 inline-block"></span> Sebagian
                        </span>
                        <span class="flex items-center gap-1.5 text-[11px] text-gray-500">
                            <span class="w-2.5 h-2.5 rounded-sm bg-gray-200 border border-gray-300 inline-block"></span> Belum
                        </span>
                    </div>
                    <div class="grid grid-cols-7 mb-1">
                        @foreach(['Sn','Sl','Rb','Km','Jm','Sb','Mg'] as $h)
                            <div class="text-center text-[10px] text-gray-300">{{ $h }}</div>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-7 gap-1">
                        @foreach($calendarDays as $day)
                            @php
                                $isToday = $day['is_today'];
                                $calendarStatus = match($day['status']) {
                                    'full' => 'lengkap',
                                    'partial' => 'sebagian',
                                    'empty' => 'belum diisi',
                                    'future' => 'belum tersedia',
                                    default => 'di luar bulan ini',
                                };
                                $calendarLabel = $day['in_month']
                                    ? \Carbon\Carbon::parse($day['date'])->translatedFormat('d F Y').': '.$calendarStatus.($isToday ? ', hari ini' : '')
                                    : null;
                                $cl      = 'relative flex items-center justify-center rounded-md text-[11px] font-medium aspect-square ';
                                $cl     .= match($day['status']) {
                                    'full'    => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-emerald-100 text-emerald-700',
                                    'partial' => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-amber-100 text-amber-600',
                                    'empty'   => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-gray-50 text-gray-400 border border-gray-200',
                                    'future'  => 'text-gray-200',
                                    default   => 'text-transparent',
                                };
                            @endphp
                            <div class="{{ $cl }}" @if($calendarLabel) role="img" aria-label="{{ $calendarLabel }}" @else aria-hidden="true" @endif>
                                {{ $day['in_month'] ? $day['day'] : '' }}
                            </div>
                        @endforeach
                    </div>
                </div>
                {{-- Ringkasan bulan lalu --}}
                @if(!empty($lastMonthSummary))
                    <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Bulan Lalu</p>
                            <span class="text-[11px] text-gray-400">{{ $lastMonthSummary['monthName'] }}</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <div class="flex-1 text-center">
                                <p class="text-[22px] font-bold {{ $lastMonthSummary['achievedPct'] >= 80 ? 'text-emerald-600' : ($lastMonthSummary['achievedPct'] >= 50 ? 'text-amber-500' : 'text-red-500') }}">
                                    {{ $lastMonthSummary['achievedPct'] }}%
                                </p>
                                <p class="text-[10px] text-gray-400">tercapai</p>
                            </div>
                            <div class="h-10 w-px bg-gray-100"></div>
                            <div class="flex-1 space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
                                    <span class="text-xs text-gray-600">{{ $lastMonthSummary['achievedCount'] }} tercapai</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-red-400 shrink-0"></span>
                                    <span class="text-xs text-gray-600">{{ $lastMonthSummary['notAchievedCount'] }} tidak tercapai</span>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                @if($trendData->count() >= 2)
                    <div class="rounded-2xl border border-gray-200 bg-white px-4 py-4">
                        <p class="text-xs text-gray-500">Indikator tercapai, 5 bulan terakhir</p>
                        <p class="mt-1 flex items-baseline gap-2 tabular-nums">
                            <span class="text-2xl font-bold text-gray-900">{{ number_format($trendLast['pct'], 1, ',', '.') }}%</span>
                            <span class="text-xs text-gray-500">{{ $trendLast['month'] }}</span>
                        </p>
                        <svg viewBox="0 0 313 40" class="mt-2 block w-full text-primary-700" role="img" aria-label="Indikator tercapai: {{ $trendLabel }}">
                            <polyline points="{{ $trendPoints }}" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                            @foreach($trendCoords as $coord)
                                <circle cx="{{ $coord['x'] }}" cy="{{ $coord['y'] }}" r="3.5" fill="#fff" stroke="currentColor" stroke-width="2.5"/>
                            @endforeach
                        </svg>
                        <div class="mt-1 grid grid-cols-5 text-center text-[10px] text-gray-400" aria-hidden="true">
                            @foreach($trendAll as $trendItem)
                                <span>{{ $trendItem['label'] }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Quick links --}}
                <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3">
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2.5">Aksi Cepat</p>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach([
                            ['url' => '/unit/laporan-unit',   'icon' => 'heroicon-s-chart-bar',       'label' => 'Laporan'],
                            ['url' => '/unit/pdsa-records',   'icon' => 'heroicon-s-arrow-path',      'label' => 'PDSA'],
                            ['url' => '/unit/atl-records',    'icon' => 'heroicon-s-clipboard-document-list', 'label' => 'ATL'],
                            ['url' => '/unit/antrian-ttd',    'icon' => 'heroicon-s-pencil',          'label' => 'TTD'],
                            ['url' => '/unit/export-history', 'icon' => 'heroicon-s-arrow-down-tray', 'label' => 'Export'],
                            ['url' => '/unit/figura-mutu',    'icon' => 'heroicon-s-photo',           'label' => 'Figura'],
                        ] as $ql)
                            <a href="{{ url($ql['url']) }}" wire:navigate
                               class="flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl border border-gray-100 bg-gray-50 px-2 py-2.5 text-center transition hover:bg-primary-50 hover:border-primary-200">
                                @svg($ql['icon'], 'w-4 h-4 text-gray-500', ['aria-hidden' => 'true'])
                                <span class="text-[10px] text-gray-600">{{ $ql['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

            </div>{{-- /kolom kanan --}}

        </div>

    @else
        {{-- ══════════════════════════════════════════════════════════════
             OPERATOR LAYOUT — full-width stack
        ══════════════════════════════════════════════════════════════ --}}

        {{-- Hero Card --}}
        <div class="rounded-3xl border border-gray-200 bg-white p-5" role="status" aria-live="polite" aria-atomic="true">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-gray-500">{{ now()->translatedFormat('l, d F Y') }}</p>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $heroConfig['iconBg'] }}">
                    @svg($heroConfig['icon'], 'w-3.5 h-3.5', ['aria-hidden' => 'true']) {{ $heroBadge }}
                </span>
            </div>
            @if($showTodayCount)
                <p class="mt-3 flex items-baseline gap-1.5 tabular-nums">
                    <span class="text-3xl font-bold text-gray-900">{{ $todayFilled }}</span>
                    <span class="text-sm text-gray-500">dari {{ $todayTotal }} indikator terisi hari ini</span>
                </p>
                <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                    <div class="h-full rounded-full bg-emerald-600 transition-[width] duration-300" style="width: {{ $todayPercent }}%"></div>
                </div>
            @endif
            <p class="{{ $showTodayCount ? 'mt-3' : 'mt-3 text-base' }} font-semibold leading-snug text-gray-900">{{ $heroConfig['title'] }}</p>
            <p class="mt-1 text-sm leading-relaxed text-gray-500">{{ $heroConfig['sub'] }}</p>
            @if(($heroConfig['btnType'] ?? '') === 'link')
                <a href="{{ $heroConfig['btnUrl'] }}" wire:navigate
                   class="mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl px-4 text-base font-semibold text-white transition {{ $heroConfig['btn'] }}">
                    @svg($heroConfig['btnIco'], 'w-5 h-5 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                </a>
            @elseif(($heroConfig['btnType'] ?? '') === 'done')
                <p class="mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-50 px-4 text-base font-semibold text-emerald-700">
                    @svg($heroConfig['btnIco'], 'w-5 h-5 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                </p>
                <p class="mt-2 text-center text-xs text-gray-500">Kembali besok untuk melanjutkan.</p>
            @endif
        </div>

        {{-- End-of-month soft warning --}}
        @if(!empty($graceHint) && !($graceHint['urgent'] ?? false) && ($graceHint['type'] ?? '') === 'endofmonth')
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 flex items-start gap-3">
                @svg('heroicon-s-calendar-days', 'w-4 h-4 text-amber-500 shrink-0 mt-0.5', ['aria-hidden' => 'true'])
                <div>
                    <p class="text-xs font-semibold text-amber-800">{{ $graceHint['label'] }}</p>
                    <p class="text-xs text-amber-700 mt-0.5">{{ $graceHint['unfilledDays'] }} hari belum terisi di bulan ini.</p>
                </div>
            </div>
        @endif

        @if($showPendingToday)
        <section class="space-y-2" aria-labelledby="perlu-diisi-judul">
            <div class="flex items-center justify-between">
                <h2 id="perlu-diisi-judul" class="text-base font-semibold text-gray-900">Perlu diisi hari ini</h2>
                @if($pendingTodayMore > 0)
                    <a href="{{ url('/unit/input-harian') }}" wire:navigate class="text-xs font-semibold text-primary-700 hover:text-primary-800">Lihat semua ({{ count($todayPendingRows) }})</a>
                @endif
            </div>
            <ul class="space-y-2">
                @foreach($pendingToday as $pendingRow)
                    <li>
                        <a href="{{ url('/unit/input-harian') }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 rounded-2xl border border-gray-200 bg-white px-4 py-2.5 transition hover:bg-gray-50">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700">
                                @svg('heroicon-o-clock', 'w-5 h-5', ['aria-hidden' => 'true'])
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-gray-900">{{ $pendingRow['name'] }}</span>
                                <span class="block text-xs text-warning-700">Belum diisi hari ini</span>
                            </span>
                            @svg('heroicon-s-chevron-right', 'w-4 h-4 shrink-0 text-gray-400', ['aria-hidden' => 'true'])
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
        @endif

        {{-- Kalender — dot-only mini grid --}}
        <div class="rounded-2xl border border-gray-200 bg-white px-4 py-4">

            <div class="flex items-center justify-between mb-2">
                <p class="text-sm font-semibold text-gray-800 capitalize">{{ $monthLabel }}</p>
                <div>
                    <span class="{{ $filledNumColor }}">{{ $filledDays }}</span>
                    <span class="text-xs text-gray-400">/ {{ $totalActiveDays }} hari</span>
                    @if($partialDays > 0)
                        <span class="text-xs text-gray-400 ml-1">· {{ $partialDays }} sebagian</span>
                    @endif
                </div>
            </div>

            {{-- Progress bar --}}
            <div class="h-1 w-full rounded-full bg-gray-100 overflow-hidden mb-3">
                <div class="h-full rounded-full transition-[width] duration-300 ease-(--ease-out) {{ $progressColor }}"
                     style="width: {{ $progressPercent }}%"></div>
            </div>

            {{-- Legend --}}
            <div class="flex items-center gap-x-4 mb-3 pb-3 border-b border-gray-100">
                <span class="flex items-center gap-1.5 text-[11px] text-gray-500">
                    <span class="w-2.5 h-2.5 rounded-sm bg-emerald-400 inline-block"></span> Lengkap
                </span>
                <span class="flex items-center gap-1.5 text-[11px] text-gray-500">
                    <span class="w-2.5 h-2.5 rounded-sm bg-amber-400 inline-block"></span> Sebagian
                </span>
                <span class="flex items-center gap-1.5 text-[11px] text-gray-500">
                    <span class="w-2.5 h-2.5 rounded-sm bg-gray-200 border border-gray-300 inline-block"></span> Belum
                </span>
            </div>

            {{-- Day labels --}}
            <div class="grid grid-cols-7 mb-1">
                @foreach(['Sn','Sl','Rb','Km','Jm','Sb','Mg'] as $h)
                    <div class="text-center text-[10px] text-gray-300">{{ $h }}</div>
                @endforeach
            </div>

            {{-- Grid dengan angka tanggal --}}
            <div class="grid grid-cols-7 gap-1">
                @foreach($calendarDays as $day)
                    @php
                        $isToday = $day['is_today'];
                        $calendarStatus = match($day['status']) {
                            'full' => 'lengkap',
                            'partial' => 'sebagian',
                            'empty' => 'belum diisi',
                            'future' => 'belum tersedia',
                            default => 'di luar bulan ini',
                        };
                        $calendarLabel = $day['in_month']
                            ? \Carbon\Carbon::parse($day['date'])->translatedFormat('d F Y').': '.$calendarStatus.($isToday ? ', hari ini' : '')
                            : null;
                        $cl      = 'relative flex items-center justify-center rounded-md text-[11px] font-medium aspect-square ';
                        $cl     .= match($day['status']) {
                            'full'    => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-emerald-100 text-emerald-700',
                            'partial' => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-amber-100 text-amber-600',
                            'empty'   => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-gray-50 text-gray-400 border border-gray-200',
                            'future'  => 'text-gray-200',
                            default   => 'text-transparent',
                        };
                    @endphp
                    <div class="{{ $cl }}" @if($calendarLabel) role="img" aria-label="{{ $calendarLabel }}" @else aria-hidden="true" @endif>
                        {{ $day['in_month'] ? $day['day'] : '' }}
                    </div>
                @endforeach
            </div>

        </div>

    @endif

</section>
