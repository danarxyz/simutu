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
            'btn'    => 'bg-amber-500 hover:bg-amber-600',
            'btnIco' => 'heroicon-s-pencil-square',
            'btnTxt' => 'Isi data sekarang',
            'btnUrl' => url('/unit/input-harian'),
        ],
        'urgent' => [
            'wrap'   => 'bg-red-50 border-red-200',
            'icon'   => 'heroicon-s-clock',
            'iconBg' => 'bg-red-100 text-red-700',
            'title'  => 'Grace period hampir habis — ' . ($graceHint['label'] ?? ''),
            'sub'    => 'Data ' . ($graceHint['prevMonthName'] ?? '') . ' terisi '
                . ($graceHint['filledDays'] ?? 0) . ' dari ' . ($graceHint['totalDays'] ?? 0)
                . ' hari. Segera lengkapi sebelum periode dikunci otomatis.',
            'tCl'    => 'text-red-900',
            'sCl'    => 'text-red-700',
            'dateCl' => 'text-red-600',
            'btnType'=> 'link',
            'btn'    => 'bg-red-600 hover:bg-red-700',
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
@endphp

<div class="space-y-3" aria-live="polite" aria-atomic="true" aria-label="Status pengisian hari ini">

    @if($isManager)
        {{-- ══════════════════════════════════════════════════════════════
             MANAGER LAYOUT — 2 kolom desktop, stack mobile
        ══════════════════════════════════════════════════════════════ --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

            {{-- Kolom kiri: hero + stat boxes + indikator + PDSA --}}
            <div class="space-y-3">

                {{-- Hero Card --}}
                <div class="rounded-2xl border px-4 py-4 shadow-sm {{ $heroConfig['wrap'] }}">
                    <div class="flex items-start gap-3">
                        <div class="shrink-0 flex items-center justify-center w-10 h-10 rounded-xl {{ $heroConfig['iconBg'] }}">
                            @svg($heroConfig['icon'], 'w-5 h-5', ['aria-hidden' => 'true'])
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-[11px] {{ $heroConfig['dateCl'] }} opacity-70 mb-0.5">
                                {{ now()->translatedFormat('l, d F Y') }}
                            </p>
                            <p class="text-sm font-bold leading-snug {{ $heroConfig['tCl'] }}">{{ $heroConfig['title'] }}</p>
                            <p class="text-xs mt-1 leading-relaxed {{ $heroConfig['sCl'] }}">{{ $heroConfig['sub'] }}</p>
                            @if($periodOpen && $periodDeadlineLabel)
                                <p class="text-[10px] mt-1.5 {{ $heroConfig['dateCl'] }} opacity-80">
                                    @svg('heroicon-s-calendar', 'w-3 h-3 inline -mt-0.5 mr-0.5', ['aria-hidden' => 'true'])
                                    Deadline pengisian {{ now()->translatedFormat('F Y') }}: {{ $periodDeadlineLabel }}
                                </p>
                            @endif
                        </div>
                    </div>
                    @if(($heroConfig['btnType'] ?? '') === 'link')
                        <a href="{{ $heroConfig['btnUrl'] }}" wire:navigate
                           class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white transition {{ $heroConfig['btn'] }}">
                            @svg($heroConfig['btnIco'], 'w-4 h-4 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                        </a>
                    @elseif(($heroConfig['btnType'] ?? '') === 'done')
                        <div class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white bg-emerald-500 opacity-75 cursor-default select-none">
                            @svg($heroConfig['btnIco'], 'w-4 h-4 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                        </div>
                        <p class="text-center text-xs text-emerald-600 mt-1.5">Kembali besok untuk melanjutkan.</p>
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

                {{-- Stat boxes 2x2 --}}
                <div class="grid grid-cols-2 gap-2">
                    <div class="rounded-2xl border border-gray-200 bg-white px-3 py-3 shadow-sm">
                        <p class="text-[20px] font-semibold {{ $kelengkapanPersen >= 80 ? 'text-emerald-600' : ($kelengkapanPersen >= 50 ? 'text-amber-500' : 'text-red-500') }}">
                            {{ $kelengkapanPersen }}%
                        </p>
                        <p class="text-[10px] text-gray-500 mt-1 leading-tight">Kelengkapan unit bulan ini</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white px-3 py-3 shadow-sm">
                        <p class="text-[20px] font-semibold {{ $indikatorBawahTarget > 0 ? 'text-red-500' : 'text-emerald-600' }}">
                            {{ $indikatorBawahTarget }}
                        </p>
                        <p class="text-[10px] text-gray-500 mt-1 leading-tight">Indikator di bawah target</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white px-3 py-3 shadow-sm">
                        <p class="text-[20px] font-semibold {{ $pdsaActionCount > 0 ? 'text-amber-500' : 'text-emerald-600' }}">
                            {{ $pdsaActionCount }}
                        </p>
                        <p class="text-[10px] text-gray-500 mt-1 leading-tight">PDSA perlu tindak lanjut</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white px-3 py-3 shadow-sm">
                        <p class="text-[20px] font-semibold {{ $ttdPendingCount > 0 ? 'text-amber-500' : 'text-emerald-600' }}">
                            {{ $ttdPendingCount }}
                        </p>
                        <p class="text-[10px] text-gray-500 mt-1 leading-tight">Dokumen menunggu TTD</p>
                    </div>
                </div>

                {{-- Status indikator --}}
                <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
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
                            <span class="text-xs font-semibold {{ $valCl }}">{{ $ind['capaian'] !== null ? round($ind['capaian'], 1) . '%' : '—' }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400 py-2">Belum ada data indikator bulan ini.</p>
                    @endforelse
                </div>

                {{-- PDSA aktif — hanya tampil kalau ada item --}}
                @if($pdsaActionCount > 0)
                    <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">PDSA Aktif</p>
                            <a href="{{ url('/unit/pdsa-records') }}" wire:navigate
                               class="text-[11px] text-blue-600 hover:text-blue-800 transition">Lihat semua →</a>
                        </div>
                        @foreach($pdsaRows as $pdsa)
                            <div class="flex items-center gap-2.5 py-2 border-b border-gray-50 last:border-b-0">
                                @if($pdsa['status'] === 'returned')
                                    <span class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-red-100 text-red-700 shrink-0">Ada masukan</span>
                                @elseif($pdsa['status'] === 'submitted')
                                    <span class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 shrink-0">Menunggu review</span>
                                @else
                                    <span class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 shrink-0">Perlu diisi</span>
                                @endif
                                <span class="text-xs text-gray-700 flex-1 truncate">{{ $pdsa['name'] }}</span>
                            </div>
                        @endforeach
                        @if($pdsaActionCount > count($pdsaRows))
                            <p class="text-[10px] text-gray-400 pt-2">+{{ $pdsaActionCount - count($pdsaRows) }} indikator lainnya</p>
                        @endif
                    </div>
                @endif

                {{-- ATL aktif — hanya tampil kalau ada item --}}
                @if($atlActionCount > 0)
                    <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">ATL Aktif</p>
                            <a href="{{ url('/unit/atl-records') }}" wire:navigate
                               class="text-[11px] text-blue-600 hover:text-blue-800 transition">Lihat semua →</a>
                        </div>
                        @foreach($atlRows as $atl)
                            <div class="flex items-center gap-2.5 py-2 border-b border-gray-50 last:border-b-0">
                                @if($atl['status'] === 'returned')
                                    <span class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-red-100 text-red-700 shrink-0">Ada masukan</span>
                                @else
                                    <span class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 shrink-0">Perlu diisi</span>
                                @endif
                                <span class="text-xs text-gray-700 flex-1 truncate">{{ $atl['name'] }}</span>
                            </div>
                        @endforeach
                        @if($atlActionCount > count($atlRows))
                            <p class="text-[10px] text-gray-400 pt-2">+{{ $atlActionCount - count($atlRows) }} indikator lainnya</p>
                        @endif
                    </div>
                @endif

                {{-- Antrian TTD --}}
                @php
                    $ttdCardWrap  = $ttdPendingCount > 0 ? 'border-amber-200 bg-amber-50 hover:bg-amber-100' : 'border-gray-200 bg-white hover:bg-gray-50';
                    $ttdIconColor = $ttdPendingCount > 0 ? 'text-amber-600' : 'text-gray-400';
                    $ttdTitleCl   = $ttdPendingCount > 0 ? 'text-amber-800' : 'text-gray-600';
                    $ttdSubCl     = $ttdPendingCount > 0 ? 'text-amber-600' : 'text-gray-400';
                    $ttdArrowCl   = $ttdPendingCount > 0 ? 'text-amber-500' : 'text-gray-300';
                    $ttdTitle     = $ttdPendingCount > 0 ? "{$ttdPendingCount} dokumen menunggu TTD" : 'Tidak ada dokumen menunggu TTD';
                    $ttdSub       = $ttdPendingCount > 0 ? 'Tap untuk buka antrian tanda tangan' : 'Antrian TTD kosong';
                @endphp
                <a href="{{ url('/unit/antrian-ttd') }}" wire:navigate
                   class="flex items-center justify-between rounded-2xl border px-4 py-3 transition shadow-sm {{ $ttdCardWrap }}">
                    <div class="flex items-center gap-2">
                        @svg('heroicon-s-pencil', "w-4 h-4 shrink-0 {$ttdIconColor}", ['aria-hidden' => 'true'])
                        <div>
                            <p class="text-xs font-semibold {{ $ttdTitleCl }}">{{ $ttdTitle }}</p>
                            <p class="text-[10px] {{ $ttdSubCl }}">{{ $ttdSub }}</p>
                        </div>
                    </div>
                    @svg('heroicon-s-arrow-right', "w-4 h-4 {$ttdArrowCl}", ['aria-hidden' => 'true'])
                </a>

            </div>{{-- /kolom kiri --}}

            {{-- Kolom kanan --}}
            <div class="space-y-3">
                <div class="rounded-2xl border border-gray-200 bg-white px-4 py-4 shadow-sm">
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
                        @foreach(['S','S','R','K','J','S','M'] as $h)
                            <div class="text-center text-[10px] text-gray-300">{{ $h }}</div>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-7 gap-1">
                        @foreach($calendarDays as $day)
                            @php
                                $isToday = $day['is_today'];
                                $cl      = 'relative flex items-center justify-center rounded-md text-[11px] font-medium aspect-square ';
                                $cl     .= match($day['status']) {
                                    'full'    => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-emerald-100 text-emerald-700',
                                    'partial' => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-amber-100 text-amber-600',
                                    'empty'   => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-gray-50 text-gray-400 border border-gray-200',
                                    'future'  => 'text-gray-200',
                                    default   => 'text-transparent',
                                };
                            @endphp
                            <div class="{{ $cl }}">
                                {{ $day['in_month'] ? $day['day'] : '' }}
                            </div>
                        @endforeach
                    </div>
                </div>
                {{-- Ringkasan bulan lalu --}}
                @if(!empty($lastMonthSummary))
                    <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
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

                {{-- Quick links --}}
                <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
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
                               class="flex flex-col items-center gap-1 rounded-xl border border-gray-100 bg-gray-50 px-2 py-2.5 text-center transition hover:bg-primary-50 hover:border-primary-200">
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
        <div class="rounded-2xl border px-4 py-4 shadow-sm {{ $heroConfig['wrap'] }}">
            <div class="flex items-start gap-3">
                <div class="shrink-0 flex items-center justify-center w-10 h-10 rounded-xl {{ $heroConfig['iconBg'] }}">
                    @svg($heroConfig['icon'], 'w-5 h-5', ['aria-hidden' => 'true'])
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] {{ $heroConfig['dateCl'] }} opacity-70 mb-0.5">
                        {{ now()->translatedFormat('l, d F Y') }}
                    </p>
                    <p class="text-sm font-bold leading-snug {{ $heroConfig['tCl'] }}">{{ $heroConfig['title'] }}</p>
                    <p class="text-xs mt-1 leading-relaxed {{ $heroConfig['sCl'] }}">{{ $heroConfig['sub'] }}</p>
                </div>
            </div>

            @if(($heroConfig['btnType'] ?? '') === 'link')
                <a href="{{ $heroConfig['btnUrl'] }}" wire:navigate
                   class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white transition {{ $heroConfig['btn'] }}">
                    @svg($heroConfig['btnIco'], 'w-4 h-4 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                </a>
            @elseif(($heroConfig['btnType'] ?? '') === 'done')
                <div class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-white bg-emerald-500 opacity-75 cursor-default select-none">
                    @svg($heroConfig['btnIco'], 'w-4 h-4 shrink-0', ['aria-hidden' => 'true']) {{ $heroConfig['btnTxt'] }}
                </div>
                <p class="text-center text-xs text-emerald-600 mt-1.5">Kembali besok untuk melanjutkan.</p>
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

        {{-- Kalender — dot-only mini grid --}}
        <div class="rounded-2xl border border-gray-200 bg-white px-4 py-4 shadow-sm">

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
                <div class="h-full rounded-full transition-all duration-500 {{ $progressColor }}"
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
                @foreach(['S','S','R','K','J','S','M'] as $h)
                    <div class="text-center text-[10px] text-gray-300">{{ $h }}</div>
                @endforeach
            </div>

            {{-- Grid dengan angka tanggal --}}
            <div class="grid grid-cols-7 gap-1">
                @foreach($calendarDays as $day)
                    @php
                        $isToday = $day['is_today'];
                        $cl      = 'relative flex items-center justify-center rounded-md text-[11px] font-medium aspect-square ';
                        $cl     .= match($day['status']) {
                            'full'    => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-emerald-100 text-emerald-700',
                            'partial' => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-amber-100 text-amber-600',
                            'empty'   => $isToday ? 'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1' : 'bg-gray-50 text-gray-400 border border-gray-200',
                            'future'  => 'text-gray-200',
                            default   => 'text-transparent',
                        };
                    @endphp
                    <div class="{{ $cl }}">
                        {{ $day['in_month'] ? $day['day'] : '' }}
                    </div>
                @endforeach
            </div>

        </div>

    @endif

</div>
