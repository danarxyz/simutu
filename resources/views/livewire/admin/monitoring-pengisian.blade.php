<div>
    {{-- ─── Breadcrumb ─────────────────────────────────────────────────────── --}}
    <nav class="flex items-center gap-1.5 text-sm text-gray-500 mb-4 flex-wrap">
        @if($level > 1)
        <button wire:click="backToLevel(1)"
                class="hover:text-primary-600 transition">
            @svg('heroicon-o-squares-2x2', 'w-4 h-4 inline')
        </button>
        @endif
        @if ($level >= 2)
            <span class="text-gray-300">›</span>
            <button wire:click="backToLevel(2)"
                    class="{{ $level === 2 ? 'font-semibold text-gray-800' : 'hover:text-primary-600 transition' }}">
                {{ $this->selectedUnitName }}
            </button>
        @endif
        @if ($level >= 3)
            <span class="text-gray-300">›</span>
            <button wire:click="backToLevel(3)"
                    class="{{ $level === 3 ? 'font-semibold text-gray-800' : 'hover:text-primary-600 transition' }}">
                Daftar Indikator · {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('D MMMM YYYY') }}
            </button>
        @endif
        @if ($level === 4)
            <span class="text-gray-300">›</span>
            <span class="font-semibold text-gray-800">Detail Indikator</span>
        @endif
    </nav>

    {{-- ─── Level 1: Unit List ─────────────────────────────────────────────── --}}
    @if ($level === 1)
        {{-- Contextual strips — grace period (current month) or edit window (prev month) --}}
        @php
            $isPrevMonth = $currentMonth === today()->subMonth()->format('Y-m');
            $daysLeft    = $this->gracePeriodDaysLeft;
            $gps         = $this->gracePeriodStats;
        @endphp
        @if(!empty($gps))
            @php
                $urgent = $gps['daysLeft'] === 0;
                $label  = $urgent ? 'Hari Ini Terakhir!' : 'Sisa '.$gps['daysLeft'].' Hari';
            @endphp
            <div class="mb-4 rounded-lg border {{ $urgent ? 'border-red-200 bg-red-50' : 'border-amber-100 bg-amber-50' }} px-4 py-2.5 flex items-center gap-2">
                @svg('heroicon-s-clock', 'w-4 h-4 shrink-0 '.($urgent ? 'text-red-400' : 'text-amber-400'))
                <span class="text-sm {{ $urgent ? 'text-red-700' : 'text-amber-700' }}">
                    Grace period <span class="font-semibold">{{ $gps['prevMonth'] }}</span>, {{ $label }}
                </span>
                <button wire:click="prevMonth"
                        class="ml-auto shrink-0 inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-medium transition
                            {{ $urgent ? 'border-red-300 text-red-600 hover:bg-red-100' : 'border-amber-300 text-amber-600 hover:bg-amber-100' }}">
                    @svg('heroicon-s-arrow-left', 'w-3 h-3')
                    Buka Bulan Lalu
                </button>
            </div>
        @elseif($isPrevMonth && $daysLeft !== null)
            <div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-2.5 flex items-center gap-2">
                @svg('heroicon-s-pencil-square', 'w-4 h-4 shrink-0 text-sky-400')
                <span class="text-sm text-sky-700">
                    Data bulan ini masih bisa diedit:
                    <span class="font-semibold">{{ $daysLeft === 0 ? 'hari ini terakhir' : 'sisa '.$daysLeft.' hari' }}</span>
                </span>
                <button wire:click="nextMonth"
                        class="ml-auto shrink-0 inline-flex items-center gap-1.5 rounded-md border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-600 hover:bg-sky-100 transition">
                    Kembali ke Bulan Ini
                    @svg('heroicon-s-arrow-right', 'w-3 h-3')
                </button>
            </div>
        @endif

        {{-- Month selector --}}
        <div class="flex items-center justify-between mb-4">
            <div class="flex items-center gap-2">
                <h2 class="text-base font-semibold text-gray-800">Status Pengisian Bulanan</h2>
                @if ($this->isMonthLocked)
                    <span x-data x-tooltip="'Grace period {{ $this->graceDays }} hari setelah akhir bulan telah lewat. Data hanya bisa diubah oleh Admin.'"
                          class="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-600 border border-red-200 cursor-help">
                        @svg('heroicon-o-lock-closed', 'w-3 h-3')
                        Periode Terkunci
                    </span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <button wire:click="prevMonth"
                        class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-500 transition text-xs">
                    @svg('heroicon-o-chevron-left', 'w-4 h-4 inline')
                </button>
                <span class="text-sm font-medium text-gray-700 capitalize w-36 text-center">
                    {{ \Carbon\Carbon::parse($currentMonth . '-01')->isoFormat('MMMM YYYY') }}
                </span>
                <button wire:click="nextMonth"
                        @if(\Carbon\Carbon::parse($currentMonth . '-01')->addMonth()->isFuture()) disabled @endif
                        class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-500 transition text-xs disabled:opacity-30 disabled:cursor-default">
                    @svg('heroicon-o-chevron-right', 'w-4 h-4 inline')
                </button>
            </div>
        </div>

        @php
            // Mode "Hari ini": status unit dihitung dari pengisian hari ini saja (hanya tampilan).
            $modeHari   = $this->isTodayView();
            $todayFill  = $modeHari ? $this->todayFill : [];
            $statsBase  = collect($this->unitStats)->map(function ($st) use ($modeHari, $todayFill) {
                if (! $modeHari || $st['status'] === 'no_indicator') {
                    return $st;
                }
                $fill = $todayFill[$st['unit']->id] ?? ['filled' => 0, 'total' => $st['total_mappings']];
                $st['today_filled'] = $fill['filled'];
                $st['today_total']  = $fill['total'];
                $st['status'] = match (true) {
                    $fill['filled'] === 0               => 'belum',
                    $fill['filled'] < $fill['total']    => 'sebagian',
                    default                             => 'lengkap',
                };

                return $st;
            });
            $statsAktif   = $statsBase->where('status', '!=', 'no_indicator');
            $unitBelumIsi = $statsAktif->where('status', 'belum')->count();
            $unitSebagian = $statsAktif->where('status', 'sebagian')->count();
        @endphp
        @if($unitBelumIsi + $unitSebagian > 0)
            <div class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
                @svg('heroicon-s-exclamation-triangle', 'mt-0.5 h-5 w-5 shrink-0 text-amber-500', ['aria-hidden' => 'true'])
                <p class="tabular-nums">
                    <span class="font-semibold">{{ $unitBelumIsi + $unitSebagian }} dari {{ $statsAktif->count() }} unit belum lengkap {{ $modeHari ? 'hari ini' : 'bulan ini' }}.</span>
                    {{ $unitBelumIsi }} belum mengisi, {{ $unitSebagian }} sebagian.
                </p>
            </div>
        @endif

        @php
            $semuaStats   = $statsBase;
            $filterAktif  = in_array($statusFilter, \App\Livewire\Admin\MonitoringPengisian::STATUS_FILTERS, true) ? $statusFilter : 'semua';
            $statsTampil  = $filterAktif === 'semua' ? $semuaStats : $semuaStats->where('status', $filterAktif)->values();
            $cariUnit     = mb_strtolower(trim($unitSearch));
            if ($cariUnit !== '') {
                $statsTampil = $statsTampil->filter(fn ($st) => str_contains(mb_strtolower($st['unit']->name), $cariUnit)
                    || str_contains(mb_strtolower((string) $st['unit']->code), $cariUnit))->values();
            }
            $chipFilters  = [
                'semua'    => ['label' => 'Semua',         'count' => $semuaStats->count()],
                'belum'    => ['label' => 'Belum mengisi', 'count' => $unitBelumIsi],
                'sebagian' => ['label' => 'Sebagian',      'count' => $unitSebagian],
                'lengkap'  => ['label' => 'Lengkap',       'count' => $statsAktif->where('status', 'lengkap')->count()],
            ];
        @endphp
        @if($currentMonth === today()->format('Y-m'))
            <div class="mb-3 inline-flex gap-1 rounded-xl bg-gray-100 p-1" role="group" aria-label="Rentang waktu">
                @foreach(['hari' => 'Hari ini', 'bulan' => 'Bulan ini'] as $rangeKey => $rangeLabel)
                    @php $rangeActive = ($modeHari ? 'hari' : 'bulan') === $rangeKey; @endphp
                    <button type="button" wire:click="setRange('{{ $rangeKey }}')" aria-pressed="{{ $rangeActive ? 'true' : 'false' }}"
                            class="inline-flex min-h-9 items-center rounded-lg px-4 text-sm transition {{ $rangeActive ? 'bg-white font-semibold text-gray-950' : 'font-medium text-gray-600 hover:text-gray-900' }}">
                        {{ $rangeLabel }}
                    </button>
                @endforeach
            </div>
        @endif
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filter status unit">
            @foreach($chipFilters as $chipKey => $chip)
                <button type="button" wire:click="setStatusFilter('{{ $chipKey }}')" aria-pressed="{{ $filterAktif === $chipKey ? 'true' : 'false' }}"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-full px-3.5 text-sm transition {{ $filterAktif === $chipKey ? 'bg-gray-900 font-semibold text-white' : 'bg-gray-100 font-medium text-gray-700 hover:bg-gray-200' }}">
                    {{ $chip['label'] }} <span class="tabular-nums">{{ $chip['count'] }}</span>
                </button>
            @endforeach
        </div>
            <label class="flex h-10 w-full items-center gap-2 rounded-xl bg-gray-100 px-3 focus-within:outline-2 focus-within:outline-primary-500 sm:w-64">
                @svg('heroicon-m-magnifying-glass', 'h-4 w-4 shrink-0 text-gray-500', ['aria-hidden' => 'true'])
                <span class="sr-only">Cari unit</span>
                <input type="search" wire:model.live.debounce.300ms="unitSearch" placeholder="Cari unit"
                       class="w-full border-0 bg-transparent p-0 text-sm text-gray-900 placeholder:text-gray-500 focus:ring-0">
            </label>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-gray-200 ">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="sticky left-0 z-10 bg-gray-50 px-4 py-3 text-left font-semibold text-gray-600 shadow-[1px_0_0_0_#e5e7eb]">Unit</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">{{ $modeHari ? 'Status Hari Ini' : 'Status Bulan Ini' }}</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">{{ $modeHari ? 'Indikator terisi hari ini' : 'Hari terlewat belum lengkap' }}</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">Input Terakhir</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">PIC</th>
                        <th class="px-4 py-3 text-right font-semibold text-gray-600">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse ($statsTampil as $stat)
                        @php
                            $statusConfig = match($stat['status']) {
                                'lengkap'      => ['label' => 'Lengkap',     'class' => 'bg-emerald-100 text-emerald-700'],
                                'sebagian'     => ['label' => 'Sebagian',    'class' => 'bg-amber-100 text-amber-700'],
                                'belum'        => ['label' => 'Belum Isi',   'class' => 'bg-red-100 text-red-700'],
                                'no_indicator' => ['label' => 'Tanpa Indikator', 'class' => 'bg-gray-100 text-gray-500'],
                                default        => ['label' => '-', 'class' => 'bg-gray-100 text-gray-400'],
                            };
                        @endphp
                        @php
                            $tooltipStatus = match($stat['status']) {
                                'lengkap'      => 'Semua ' . $stat['total_mappings'] . ' indikator terisi tiap hari',
                                'sebagian'     => $stat['days_filled'] . ' hari semua indikator lengkap dari ' . $stat['days_elapsed'] . ' hari berjalan',
                                'belum'        => 'Belum ada hari di mana semua indikator terisi',
                                'no_indicator' => 'Unit belum memiliki indikator aktif',
                                default        => '',
                            };
                            if ($modeHari && isset($stat['today_total'])) {
                                $tooltipStatus = $stat['today_filled'].' dari '.$stat['today_total'].' indikator terisi hari ini';
                            }
                            $fillPct = $stat['days_elapsed'] > 0
                                ? round($stat['days_filled'] / $stat['days_elapsed'] * 100)
                                : 0;
                            $barColor = match($stat['status']) {
                                'lengkap'  => 'bg-emerald-500',
                                'sebagian' => 'bg-amber-400',
                                'belum'    => 'bg-red-300',
                                default    => 'bg-gray-200',
                            };
                        @endphp
                        <tr class="group hover:bg-gray-50 transition">
                            <td class="sticky left-0 z-10 bg-white group-hover:bg-gray-50 px-4 py-3 shadow-[1px_0_0_0_#e5e7eb]">
                                <div class="font-medium text-gray-800">{{ $stat['unit']->name }}</div>
                                <div class="text-xs text-gray-400">{{ $stat['unit']->code }}</div>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span x-data x-tooltip="'{{ $tooltipStatus }}'"
                                      class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $statusConfig['class'] }} cursor-help">
                                    {{ $statusConfig['label'] }}
                                </span>
                                @php
                                    $periodBadge = match($stat['period_state'] ?? null) {
                                        'terkunci'          => ['Terkunci',          'bg-gray-100 text-gray-700',       'heroicon-m-lock-closed'],
                                        'perlu_perbaikan'   => ['Perlu perbaikan',   'bg-danger-50 text-danger-700',    'heroicon-m-x-circle'],
                                        'menunggu_validasi' => ['Menunggu validasi', 'bg-sky-50 text-sky-700',          'heroicon-m-clock'],
                                        'tervalidasi'       => ['Tervalidasi',       'bg-success-50 text-success-700',  'heroicon-m-check-circle'],
                                        default             => null,
                                    };
                                @endphp
                                @if($periodBadge)
                                    <span class="mt-1 flex items-center justify-center gap-1 text-[11px] font-semibold">
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 {{ $periodBadge[1] }}">
                                            @svg($periodBadge[2], 'h-3 w-3', ['aria-hidden' => 'true']) {{ $periodBadge[0] }}
                                        </span>
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($modeHari && isset($stat['today_total']))
                                    @php $todayPct = $stat['today_total'] > 0 ? round($stat['today_filled'] / $stat['today_total'] * 100) : 0; @endphp
                                    <span class="text-sm tabular-nums text-gray-700">{{ $stat['today_filled'] }} / {{ $stat['today_total'] }} indikator</span>
                                    <div class="mt-1.5 h-2 bg-gray-100 rounded-full overflow-hidden w-24 mx-auto" aria-hidden="true">
                                        <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $todayPct }}%"></div>
                                    </div>
                                @elseif ($stat['status'] !== 'no_indicator')
                                    @php
                                        $isCurrentMonthStat = $currentMonth === today()->format('Y-m');
                                        $tooltipHari = $isCurrentMonthStat
                                            ? 'Dari ' . $stat['days_elapsed'] . ' hari yang sudah berlalu bulan ini, ' . $stat['days_filled'] . ' hari semua ' . $stat['total_mappings'] . ' indikator terisi lengkap'
                                            : $stat['days_filled'] . ' dari ' . $stat['days_elapsed'] . ' hari di bulan ini semua ' . $stat['total_mappings'] . ' indikator terisi lengkap';
                                    @endphp
                                    <div x-data x-tooltip="'{{ $tooltipHari }}'" class="cursor-help">
                                        <span class="text-sm tabular-nums text-gray-700">{{ $stat['days_filled'] }} / {{ $stat['days_elapsed'] }} hari</span>
                                        <div class="mt-1.5 h-2 bg-gray-100 rounded-full overflow-hidden w-24 mx-auto">
                                            <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $fillPct }}%"></div>
                                        </div>
                                    </div>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center text-gray-700">
                                    {{ $stat['last_input']
                                        ? \Carbon\Carbon::parse($stat['last_input'])->isoFormat('D MMM YYYY HH:mm')
                                        : '-' }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($stat['pic'])
                                    @php
                                        $phone = $stat['pic']->phone_number;
                                        $maskedPhone = $phone
                                            ? substr($phone, 0, 4) . str_repeat('*', max(0, strlen($phone) - 7)) . substr($phone, -3)
                                            : null;
                                    @endphp
                                    <div x-data="{ phone: @js($phone) }"
                                         x-tooltip="phone ? 'WA: ' + phone : 'Nomor WA belum diisi'"
                                         class="text-gray-700 cursor-help">{{ $stat['pic']->name }}</div>
                                    @if ($maskedPhone)
                                        <div class="text-xs text-gray-400 mt-0.5 font-mono">{{ $maskedPhone }}</div>
                                    @endif
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($stat['status'] !== 'no_indicator')
                                    <div class="inline-flex items-center gap-1.5">
                                        <button wire:click="selectUnit({{ $stat['unit']->id }})"
                                                class="inline-flex items-center gap-1 rounded-lg bg-primary-50 hover:bg-primary-100 text-primary-700 px-3 py-1.5 text-xs font-medium transition">
                                            @svg('heroicon-o-eye', 'w-4 h-4')
                                            Monitor
                                        </button>
                                        @if ($stat['pic']?->phone_number)
                                            <button wire:click="openWaModal({{ $stat['unit']->id }})"
                                                    class="inline-flex items-center gap-1 rounded-lg bg-green-50 hover:bg-green-100 text-green-700 border border-green-200 px-3 py-1.5 text-xs font-medium transition">
                                                @svg('heroicon-o-chat-bubble-left-ellipsis', 'w-4 h-4')
                                                WA
                                            </button>
                                        @else
                                            <span x-data x-tooltip="'PIC belum punya nomor WA'"
                                                  class="inline-flex items-center gap-1 rounded-lg bg-gray-50 text-gray-300 border border-gray-200 px-3 py-1.5 text-xs font-medium cursor-not-allowed select-none">
                                                @svg('heroicon-o-chat-bubble-left-ellipsis', 'w-4 h-4')
                                                WA
                                            </span>
                                        @endif
                                        <a href="{{ route('filament.admin.pages.laporan-unit', ['unit' => $stat['unit']->id, 'bulan' => $currentMonth]) }}"
                                           x-data x-tooltip="'Lihat Laporan'"
                                           class="inline-flex items-center justify-center rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-500 hover:text-primary-600 w-8 h-8 transition">
                                            @svg('heroicon-o-chart-bar', 'w-4 h-4')
                                        </a>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-gray-400 text-sm">
                                {{ $cariUnit !== '' ? 'Tidak ada unit yang cocok dengan pencarian.' : ($filterAktif === 'semua' ? 'Belum ada unit aktif.' : 'Tidak ada unit dengan status ini.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ─── Level 2: Calendar ──────────────────────────────────────────────── --}}
    @if ($level === 2)
        {{-- Header: Back + Actions --}}
        <div class="flex items-center justify-between mb-4">
            <button wire:click="backToLevel(1)"
                    class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-primary-600 transition">
                @svg('heroicon-o-arrow-left', 'w-4 h-4')
                Kembali ke Semua Unit
            </button>
            <div class="inline-flex items-center gap-1.5">
                @if ($editModeUnlocked)
                    <button wire:click="lockEditMode"
                            class="inline-flex items-center gap-1 rounded-lg border border-red-200 hover:bg-red-50 text-red-600 px-3 py-1.5 text-xs font-medium transition">
                        @svg('heroicon-o-lock-closed', 'w-4 h-4')
                        Nonaktifkan Edit
                    </button>
                @else
                    <button wire:click="openUnlock"
                            class="inline-flex items-center gap-1 rounded-lg border border-primary-200 hover:bg-primary-50 text-primary-600 px-3 py-1.5 text-xs font-medium transition">
                        @svg('heroicon-o-lock-open', 'w-4 h-4')
                        Mode Lanjutan
                    </button>
                @endif
                <button wire:click="openTimeline({{ $selectedUnitId }})"
                        class="inline-flex items-center gap-1 rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-600 px-3 py-1.5 text-xs font-medium transition">
                    @svg('heroicon-o-clock', 'w-4 h-4')
                    Timeline
                </button>
                <button wire:click="openReopenModal({{ $selectedUnitId }})"
                        class="inline-flex items-center gap-1 rounded-lg border border-amber-200 hover:bg-amber-50 text-amber-600 px-3 py-1.5 text-xs font-medium transition">
                    @svg('heroicon-o-lock-open', 'w-4 h-4')
                    Buka Periode
                </button>
            </div>
        </div>

        {{-- Month navigation --}}
        <div class="flex items-center gap-4 mb-4">
            <button wire:click="prevMonth" wire:loading.attr="disabled"
                    class="p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition disabled:opacity-30">
                @svg('heroicon-o-chevron-left', 'w-5 h-5')
            </button>
            <span class="font-semibold text-gray-800 capitalize text-lg">{{ $this->calendarMonthLabel }}</span>
            @php $isFutureMonth = \Carbon\Carbon::parse($currentMonth . '-01')->addMonth()->isFuture(); @endphp
            <button wire:click="nextMonth"
                    @if($isFutureMonth) disabled @endif
                    wire:loading.attr="disabled"
                    class="p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition disabled:opacity-30 disabled:cursor-default">
                @svg('heroicon-o-chevron-right', 'w-5 h-5')
            </button>
            <div wire:loading wire:target="prevMonth,nextMonth" class="ml-2">
                <x-filament::loading-indicator class="h-5 w-5 text-primary-500" />
            </div>
        </div>

        {{-- Matrix table --}}
        @php
            $matrixRows = $this->matrixData;
            $daysInMonth = $this->matrixDaysInMonth;
            $todayDay = $this->matrixTodayDay;
        @endphp

        @if (count($matrixRows) === 0)
            <div class="bg-white rounded-xl border border-gray-200 p-8 text-center text-gray-400 text-sm">
                Tidak ada indikator terdaftar untuk unit ini pada tahun berjalan.
            </div>
        @else
            {{-- Scroll hint --}}
            <div class="text-xs text-gray-400 mb-2 flex items-center gap-1"
                 x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)">
                @svg('heroicon-o-arrows-right-left', 'w-3.5 h-3.5')
                <span>Geser ke kanan untuk melihat semua tanggal (Shift+Scroll di desktop)</span>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto" data-drag-scroll
                     x-data="{
                         el: null,
                         isDown: false, startX: 0, scrollLeft: 0,
                         init() {
                             this.el = this.$el;
                             this.el.addEventListener('mousedown', (e) => { this.isDown = true; this.startX = e.pageX - this.el.offsetLeft; this.scrollLeft = this.el.scrollLeft; this.el.style.cursor = 'grabbing'; });
                             this.el.addEventListener('mouseleave', () => { this.isDown = false; this.el.style.cursor = ''; });
                             this.el.addEventListener('mouseup', () => { this.isDown = false; this.el.style.cursor = ''; });
                             this.el.addEventListener('mousemove', (e) => { if (!this.isDown) return; e.preventDefault(); const x = e.pageX - this.el.offsetLeft; this.el.scrollLeft = this.scrollLeft - (x - this.startX); });
                         }
                     }">
                    <table class="w-full text-sm border-collapse">
                        <thead class="bg-gray-50 sticky top-0 z-10">
                            <tr>
                                <th class="sticky left-0 z-20 bg-gray-50 px-3 py-2.5 text-left text-xs font-semibold text-gray-600 min-w-[48px] border-r border-gray-200">
                                    No
                                </th>
                                <th class="sticky left-[48px] z-20 bg-gray-50 px-3 py-2.5 text-left text-xs font-semibold text-gray-600 min-w-[280px] border-r border-gray-200">
                                    Indikator
                                </th>
                                <th class="px-2 py-2.5 text-center text-xs font-semibold text-gray-600 min-w-[60px] border-r border-gray-200">
                                    Target
                                </th>
                                @for ($d = 1; $d <= $daysInMonth; $d++)
                                    <th class="px-0.5 py-2.5 text-center text-xs font-semibold min-w-[72px] border-r border-gray-200
                                        {{ $d === $todayDay ? 'bg-primary-50 text-primary-700' : 'text-gray-500' }}">
                                        {{ $d }}
                                    </th>
                                @endfor
                                <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 min-w-[90px] border-r border-gray-200 bg-primary-50/40">
                                    Rerata
                                </th>
                                <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-600 min-w-[100px]">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($matrixRows as $idx => $row)
                                <tr class="hover:bg-gray-50/50 transition">
                                    {{-- No --}}
                                    <td class="sticky left-0 z-10 bg-white px-3 py-2 text-center text-xs text-gray-500 border-r border-gray-200 font-medium">
                                        {{ $idx + 1 }}
                                    </td>
                                    {{-- Indikator --}}
                                    <td class="sticky left-[48px] z-10 bg-white px-3 py-2 border-r border-gray-200">
                                        <div class="max-w-[280px]">
                                            <p class="text-xs font-medium text-gray-800 leading-snug line-clamp-2" title="{{ $row['judul'] }}">
                                                {{ $row['judul'] }}
                                            </p>
                                            @if ($row['kode'])
                                                <p class="text-[10px] text-gray-400 mt-0.5">{{ $row['kode'] }}</p>
                                            @endif
                                        </div>
                                    </td>
                                    {{-- Target --}}
                                    <td class="px-2 py-2 text-center text-xs text-gray-500 border-r border-gray-200">
                                        {{ $row['target_label'] }}
                                    </td>
                                    {{-- Day cells --}}
                                    @for ($d = 1; $d <= $daysInMonth; $d++)
                                        @php $cell = $row['days'][$d]; @endphp
                                        <td class="px-0.5 py-1.5 text-center border-r border-gray-200 dark:border-white/10 min-w-[72px]
                                            {{ $d === $todayDay ? 'bg-primary-50/20' : '' }}">

                                            @if ($cell['future'])
                                                <div class="h-10"></div>

                                            @elseif ($cell['empty'])
                                                @if ($editModeUnlocked)
                                                    <button wire:click="openEditFromMatrix({{ $row['mapping_id'] }}, '{{ $cell['date'] }}')"
                                                            class="flex items-center justify-center h-10 w-full group/link">
                                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[11px] font-medium
                                                                     border border-dashed border-gray-300
                                                                     text-gray-400
                                                                     group-hover/link:border-primary-400 group-hover/link:bg-primary-50 group-hover/link:text-primary-600
                                                                     transition">
                                                            @svg('heroicon-o-pencil-square', 'w-3 h-3 shrink-0')
                                                            Isi
                                                        </span>
                                                    </button>
                                                @else
                                                    <div class="flex items-center justify-center h-10">
                                                        <span class="text-gray-300 text-xs">-</span>
                                                    </div>
                                                @endif

                                            @elseif ($cell['no_patient'])
                                                @php
                                                    $noPatientLabel = 'Tidak ada pasien atau kegiatan pada ' . \Carbon\Carbon::parse($cell['date'])->isoFormat('D MMMM YYYY');
                                                @endphp
                                                @if($editModeUnlocked)
                                                    <button type="button"
                                                            wire:click="openEditFromMatrix({{ $row['mapping_id'] }}, '{{ $cell['date'] }}')"
                                                            class="flex h-10 w-full flex-col items-center justify-center rounded transition hover:bg-primary-50 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1"
                                                            aria-label="{{ $noPatientLabel }}. Tekan untuk mengubah data.">
                                                        <span class="text-sm font-medium text-gray-400 tabular-nums leading-none">0/0</span>
                                                        <span class="text-[10px] text-gray-300 leading-none mt-0.5 uppercase tracking-wide">nihil</span>
                                                    </button>
                                                @else
                                                    <div class="flex flex-col items-center justify-center h-10 cursor-default"
                                                         title="Tidak ada pasien/kegiatan"
                                                         aria-label="{{ $noPatientLabel }}">
                                                        <span class="text-sm font-medium text-gray-400 tabular-nums leading-none">0/0</span>
                                                        <span class="text-[10px] text-gray-300 leading-none mt-0.5 uppercase tracking-wide">nihil</span>
                                                    </div>
                                                @endif

                                            @else
                                                @php
                                                    $pct = $cell['capaian_label'] ?? rtrim(rtrim(number_format($cell['capaian'], 2, '.', ''), '0'), '.').'%';
                                                    $isAbsolute = $cell['is_absolute'] ?? false;
                                                    $nFmt = rtrim(rtrim(number_format($cell['n'], 2, '.', ''), '0'), '.');
                                                    $dFmt = $cell['d'] === null ? '-' : rtrim(rtrim(number_format($cell['d'], 2, '.', ''), '0'), '.');
                                                    $adminEditedLabel = $cell['admin_edited'] ? ' Data diubah admin.' : '';
                                                    $capaianLabel = $isAbsolute
                                                        ? "Capaian {$pct}.{$adminEditedLabel}"
                                                        : "Capaian {$pct}. N {$nFmt}, D {$dFmt}.{$adminEditedLabel}";
                                                    $cellTitle = $isAbsolute
                                                        ? "Capaian: {$pct}"
                                                        : "N={$nFmt}, D={$dFmt}&#10;Capaian: {$pct}";
                                                    $color = match($cell['status']) {
                                                        'Tercapai'       => 'text-success-600',
                                                        'Tidak Tercapai' => 'text-danger-600',
                                                        default          => 'text-gray-700',
                                                    };
                                                @endphp
                                                @if($editModeUnlocked)
                                                    <button type="button"
                                                            wire:click="openEditFromMatrix({{ $row['mapping_id'] }}, '{{ $cell['date'] }}')"
                                                            class="flex h-10 w-full flex-col items-center justify-center rounded transition hover:bg-primary-50 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1"
                                                            title="{!! $cellTitle !!}{{ $cell['admin_edited'] ? '&#10;Diubah admin' : '' }}"
                                                            aria-label="{{ $capaianLabel }} Tekan untuk mengubah data.">
                                                        <span class="text-sm font-semibold leading-none {{ $color }}">{{ $pct }}</span>
                                                        @unless ($isAbsolute)
                                                            <span class="text-[10px] text-gray-400 leading-none mt-0.5 tabular-nums">{{ $nFmt }}/{{ $dFmt }}</span>
                                                        @endunless
                                                        @if ($cell['admin_edited'])
                                                            <span class="inline-block w-1.5 h-1.5 rounded-full bg-amber-400 mt-0.5" aria-label="Diubah admin"></span>
                                                        @endif
                                                    </button>
                                                @else
                                                    <div class="flex flex-col items-center justify-center h-10 rounded transition"
                                                         title="{!! $cellTitle !!}{{ $cell['admin_edited'] ? '&#10;Diubah admin' : '' }}"
                                                         aria-label="{{ $capaianLabel }}">
                                                        <span class="text-sm font-semibold leading-none {{ $color }}">{{ $pct }}</span>
                                                        @unless ($isAbsolute)
                                                            <span class="text-[10px] text-gray-400 leading-none mt-0.5 tabular-nums">{{ $nFmt }}/{{ $dFmt }}</span>
                                                        @endunless
                                                        @if ($cell['admin_edited'])
                                                            <span class="inline-block w-1.5 h-1.5 rounded-full bg-amber-400 mt-0.5" aria-label="Diubah admin"></span>
                                                        @endif
                                                    </div>
                                                @endif
                                            @endif

                                        </td>
                                    @endfor
                                    {{-- Akumulasi / Rerata --}}
                                    <td class="px-3 py-2 text-center align-middle border-r border-gray-200 bg-primary-50/40">
                                        @if ($row['akumulasi_capaian'] !== null)
                                            @php
                                                $af = $row['akumulasi_label'] ?? rtrim(rtrim(number_format($row['akumulasi_capaian'], 2, '.', ''), '0'), '.').'%';
                                                $ac = match($row['akumulasi_status']) {
                                                    'Tercapai'       => 'text-success-600',
                                                    'Tidak Tercapai' => 'text-danger-600',
                                                    default          => 'text-gray-900',
                                                };
                                            @endphp
                                            <div class="flex flex-col items-center gap-0.5">
                                                <span class="text-base font-bold {{ $ac }}">{{ $af }}</span>
                                                @unless ($row['is_absolute'] ?? false)
                                                    <span class="text-[10px] text-gray-400 tabular-nums">
                                                        {{ number_format($row['total_n']) }}/{{ number_format($row['total_d']) }}
                                                    </span>
                                                @endunless
                                            </div>
                                        @else
                                            <span class="text-gray-300">-</span>
                                        @endif
                                    </td>
                                    {{-- Status --}}
                                    <td class="px-3 py-2 text-center align-middle">
                                        @if ($row['akumulasi_status'] === 'Tercapai')
                                            <x-filament::badge color="success" size="sm">Tercapai</x-filament::badge>
                                        @elseif ($row['akumulasi_status'] === 'Tidak Tercapai')
                                            <x-filament::badge color="danger" size="sm">Tidak Tercapai</x-filament::badge>
                                        @else
                                            <span class="text-gray-400 text-xs italic">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Legend --}}
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-3 text-xs text-gray-500">
                <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-success-500"></span> Tercapai</span>
                <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-danger-500"></span> Tidak Tercapai</span>
                <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-amber-400"></span> Diubah admin</span>
                <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-gray-300"></span> Belum diisi</span>
            </div>
        @endif
    @endif

    {{-- ─── Level 3: Indicator List ────────────────────────────────────────── --}}
    @if ($level === 3)
        <button wire:click="backToLevel(2)"
                class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-primary-600 mb-4 transition">
            @svg('heroicon-o-arrow-left', 'w-4 h-4')
            Kembali ke Kalender {{ $this->selectedUnitName }}
        </button>
        <div class="mb-3">
            <p class="text-sm text-gray-500">
                Tanggal: <span class="font-semibold text-gray-700">
                    {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('dddd, D MMMM YYYY') }}
                </span>
            </p>
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 ">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Indikator</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">Status</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">N (Numerator)</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">D (Denumerator)</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">Target</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600">Capaian</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse ($this->indicatorList as $row)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="px-4 py-3 font-medium text-gray-800 max-w-xs">
                                {{ $row['judul'] }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($row['day_status'] === 'filled')
                                    @if ($row['status'] === 'Tercapai')
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Tercapai</span>
                                    @elseif ($row['status'] === 'Tidak Tercapai')
                                        <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">Tidak Tercapai</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-500">Terisi</span>
                                    @endif
                                @elseif ($row['day_status'] === 'no_patient')
                                    <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-600">Tanpa Pasien</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-400">Belum Isi</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center text-gray-700">
                                {{ $row['n'] ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-center text-gray-700">
                                {{ $row['d'] ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-center text-gray-500 text-sm">
                                {{ $row['target_label'] ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-center text-gray-700">
                                {{ $row['capaian'] !== null ? ($row['capaian_label'] ?? $row['capaian'].'%') : '-' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button wire:click="selectMapping({{ $row['mapping_id'] }})"
                                        class="inline-flex items-center gap-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 px-3 py-1.5 text-xs font-medium transition">
                                    @svg('heroicon-o-table-cells', 'w-4 h-4')
                                    Data Harian
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-400 text-sm">
                                Tidak ada indikator untuk unit ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ─── Level 4: Indicator Detail ─────────────────────────────────────── --}}
    @if ($level === 4)
        <button wire:click="backToLevel(3)"
                class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-primary-600 mb-4 transition">
            @svg('heroicon-o-arrow-left', 'w-4 h-4')
            Kembali ke Daftar Indikator {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('D MMMM YYYY') }}
        </button>
        @php $detail = $this->indicatorDetail; @endphp
        @if ($detail)
            <div class="space-y-4">
                {{-- Indicator header card --}}
                <div class="bg-white rounded-xl border border-gray-200 p-4">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h3 class="font-semibold text-gray-900 text-base leading-snug">
                                {{ $detail['indicator']->judul_indikator }}
                            </h3>
                            <p class="text-xs text-gray-500 mt-1">
                                Target:
                                <span class="font-semibold text-gray-700">
                                    {{ $detail['target_label'] ?? '-' }}
                                </span>
                                &nbsp;·&nbsp;
                                Tipe: {{ $detail['target_type'] === 'maximize' ? 'Naik' : 'Turun' }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            @if ($detail['akumulasi'] !== null)
                                <div class="text-2xl font-bold {{ $detail['akumulasi_status'] === 'Tercapai' ? 'text-emerald-600' : 'text-red-600' }}">
                                    {{ $detail['akumulasi_label'] ?? $detail['akumulasi'].'%' }}
                                </div>
                                <div class="text-xs {{ $detail['akumulasi_status'] === 'Tercapai' ? 'text-emerald-500' : 'text-red-500' }} font-semibold mt-0.5">
                                    {{ $detail['akumulasi_status'] }}
                                </div>
                            @else
                                <div class="text-lg text-gray-400 font-semibold">-</div>
                                <div class="text-xs text-gray-400">Belum ada data</div>
                            @endif
                            <div class="text-xs text-gray-400 mt-1">Kumulatif bulan ini</div>
                        </div>
                    </div>
                </div>

                {{-- Daily data table --}}
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
                        <h4 class="font-semibold text-gray-700 text-sm">Data Harian</h4>
                        <div class="flex items-center gap-3">
                            <span class="text-xs text-gray-400 capitalize">
                                {{ \Carbon\Carbon::parse($currentMonth . '-01')->isoFormat('MMMM YYYY') }}
                            </span>
                            @if ($editModeUnlocked)
                                <button wire:click="lockEditMode"
                                        class="inline-flex items-center gap-1 text-xs text-red-500 hover:text-red-700 transition">
                                    @svg('heroicon-o-lock-closed', 'w-3.5 h-3.5')
                                    Nonaktifkan
                                </button>
                            @else
                                <button wire:click="openUnlock"
                                        class="inline-flex items-center gap-1 text-xs text-primary-600 hover:text-primary-800 transition">
                                    @svg('heroicon-o-lock-open', 'w-3.5 h-3.5')
                                    Mode Lanjutan
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500">Tanggal</th>
                                    <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">N (Numerator)</th>
                                    <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">D (Denumerator)</th>
                                    <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">Capaian</th>
                                    <th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50 bg-white">
                                @foreach ($detail['daily_rows'] as $row)
                                    @if (! $row['future'])
                                        <tr class="{{ $row['filled'] ? '' : 'opacity-40' }} hover:bg-gray-50 transition">
                                            <td class="px-4 py-1.5 text-gray-700 text-xs">
                                                <span class="inline-flex items-center gap-1.5">
                                                    {{ \Carbon\Carbon::parse($row['date'])->isoFormat('D MMM') }}
                                                    @if ($row['admin_edited'])
                                                        <span x-data x-tooltip="'Diubah oleh Admin'"
                                                              class="inline-block w-1.5 h-1.5 rounded-full bg-amber-400 cursor-help shrink-0"></span>
                                                    @endif
                                                </span>
                                            </td>
                                            <td class="px-4 py-1.5 text-center text-gray-700 text-xs">
                                                {{ $row['n'] ?? '-' }}
                                            </td>
                                            <td class="px-4 py-1.5 text-center text-gray-700 text-xs">
                                                {{ $row['d'] ?? '-' }}
                                            </td>
                                            <td class="px-4 py-1.5 text-center text-xs">
                                                @if ($row['capaian'] !== null)
                                                    {{ $row['capaian_label'] ?? $row['capaian'].'%' }}
                                                @elseif ($row['filled'])
                                                    <span class="text-sky-500">Tanpa Pasien</span>
                                                @else
                                                    <span class="text-gray-300">-</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-1.5 text-right">
                                                @if ($editModeUnlocked)
                                                    <button wire:click="openEdit('{{ $row['date'] }}')"
                                                            class="text-xs text-primary-600 hover:text-primary-800 transition">
                                                        Edit
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- PIC info --}}
                @if ($detail['pic'])
                <div class="bg-white rounded-xl border border-gray-200 p-4">
                    <div class="text-xs text-gray-500 mb-1">PIC Unit</div>
                    <div class="font-medium text-gray-800">{{ $detail['pic']->name }}</div>
                    @if ($detail['pic']->phone_number)
                        <div class="text-xs text-gray-500 mt-0.5">{{ $detail['pic']->phone_number }}</div>
                    @else
                        <div class="text-xs text-gray-400 mt-0.5 italic">Nomor WA belum diisi</div>
                    @endif
                </div>
                @endif
            </div>
        @endif
    @endif

    {{-- ─── WA Reminder Modal ─────────────────────────────────────────────── --}}
    @if ($showWaModal)
        @php $wad = $this->waModalData; @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6" role="dialog" aria-modal="true" aria-labelledby="wa-reminder-title">
                {{-- Header --}}
                <h3 id="wa-reminder-title" class="font-semibold text-gray-900 text-base mb-1">Kirim WA Reminder</h3>
                <p class="text-sm text-gray-500 mb-4">
                    ke <span class="font-medium text-gray-700">{{ $wad['unit']->name ?? '-' }}</span>
                </p>

                <div class="space-y-4">
                    {{-- Recipient info --}}
                    <div class="text-sm text-gray-600">
                        <span class="font-medium text-gray-800">{{ $wad['pic']?->name ?? '-' }}</span>
                        @if ($wad['pic']?->phone_number)
                            @php $p = $wad['pic']->phone_number; @endphp
                            <span class="text-gray-400 font-mono ml-2">
                                {{ substr($p, 0, 4) . str_repeat('*', max(0, strlen($p) - 7)) . substr($p, -3) }}
                            </span>
                        @else
                            <span class="text-red-500 ml-2">nomor WA belum diisi</span>
                        @endif
                    </div>

                    {{-- Editable message textarea --}}
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-sm font-medium text-gray-700" for="wa-message-input">
                                Pesan
                            </label>
                            @if ($wad['template'])
                                <span class="text-xs text-gray-400">
                                    dari template: <em>{{ $wad['template']->name }}</em>
                                    &middot;
                                    <button type="button" wire:click="$set('waMessage', '')"
                                            class="text-primary-500 hover:text-primary-700 transition">hapus</button>
                                </span>
                            @else
                                <a href="{{ \App\Filament\Admin\Resources\WaTemplateResource::getUrl('create') }}"
                                   target="_blank"
                                   class="inline-flex items-center gap-1 text-xs text-amber-600 hover:text-amber-800 font-medium">
                                    @svg('heroicon-o-plus-circle', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                                    Buat template
                                </a>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-1.5 mb-2">
                            @foreach($wad['context'] as $ctx)
                                <button type="button"
                                        data-val="{{ $ctx['value'] }}"
                                        onclick="
                                            const ta  = document.getElementById('wa-message-input');
                                            const ins = this.dataset.val;
                                            const s   = ta.selectionStart ?? ta.value.length;
                                            const e   = ta.selectionEnd   ?? ta.value.length;
                                            ta.focus();
                                            document.execCommand('insertText', false, ins) ||
                                                (ta.value = ta.value.slice(0, s) + ins + ta.value.slice(e),
                                                 ta.setSelectionRange(s + ins.length, s + ins.length));
                                            ta.dispatchEvent(new Event('input',  { bubbles: true }));
                                            ta.dispatchEvent(new Event('change', { bubbles: true }));
                                        "
                                        x-tooltip="@js($ctx['value'])"
                                        aria-label="Sisipkan {{ $ctx['label'] }} ke pesan"
                                        class="inline-flex items-center gap-1 rounded-full border border-gray-200 bg-gray-50 hover:bg-primary-50 hover:border-primary-300 hover:text-primary-700 px-2.5 py-1 text-xs font-medium text-gray-600 transition">
                                    <span class="text-gray-400">+</span>{{ $ctx['label'] }}
                                </button>
                            @endforeach
                        </div>
                        <div x-data="{
                                count: {{ mb_strlen($waMessage) }},
                                wrapWa(mark) {
                                    const ta  = document.getElementById('wa-message-input');
                                    const s   = ta.selectionStart;
                                    const e   = ta.selectionEnd;
                                    const sel = ta.value.slice(s, e);
                                    const ins = sel.length ? mark + sel + mark : mark + mark;
                                    document.execCommand('insertText', false, ins) ||
                                        (ta.value = ta.value.slice(0, s) + ins + ta.value.slice(e));
                                    const cur = sel.length ? s + ins.length : s + mark.length;
                                    ta.setSelectionRange(cur, cur);
                                    ta.focus();
                                    ta.dispatchEvent(new Event('input',  { bubbles: true }));
                                    ta.dispatchEvent(new Event('change', { bubbles: true }));
                                    this.count = ta.value.length;
                                }
                             }">
                            {{-- Toolbar + textarea sebagai satu unit --}}
                            <div class="rounded-lg border border-gray-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 overflow-hidden">
                                @include('filament.schemas.wa-format-toolbar', ['targetId' => 'wa-message-input'])
                                <textarea id="wa-message-input"
                                          wire:model="waMessage"
                                          @error('waMessage') aria-invalid="true" aria-describedby="wa-message-error" @enderror
                                          @input="count = $event.target.value.length"
                                          rows="7"
                                          placeholder="Ketik pesan WA di sini..."
                                          class="w-full px-3 py-2 text-sm font-mono leading-relaxed outline-none resize-none bg-white"></textarea>
                            </div>
                            <div class="flex items-center justify-between mt-1">
                                @error('waMessage')
                                    <p id="wa-message-error" role="alert" class="text-xs text-red-500">{{ $message }}</p>
                                @else
                                    <p class="text-xs text-gray-400">
                                        @if ($wad['template'])
                                            Bisa diedit sebelum dikirim.
                                        @else
                                            Tidak ada template aktif, tulis pesan manual.
                                        @endif
                                    </p>
                                @enderror
                                <span x-text="count + ' karakter'" class="text-xs text-gray-300 shrink-0 ml-2"></span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="flex justify-end gap-2 mt-6">
                    <button type="button" wire:click="$set('showWaModal', false)"
                            class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 transition">
                        Batal
                    </button>
                    <button type="button" wire:click="sendWaReminder"
                            wire:loading.attr="disabled"
                            wire:loading.class="opacity-60 cursor-wait"
                            @disabled(blank($wad['pic']?->phone_number))
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium bg-primary-600 hover:bg-primary-700 text-white rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-primary-600">
                        <span wire:loading.remove wire:target="sendWaReminder" class="inline-flex items-center gap-1.5">
                            @svg('heroicon-o-paper-airplane', 'w-4 h-4', ['aria-hidden' => 'true'])
                            Kirim Sekarang
                        </span>
                        <span wire:loading wire:target="sendWaReminder" class="inline-flex items-center gap-1.5">
                            <svg class="animate-spin w-4 h-4" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            Mengirim...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ─── Unlock Modal ───────────────────────────────────────────────────── --}}
    @if ($showUnlockModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-sm mx-4 p-6" role="dialog" aria-modal="true" aria-labelledby="unlock-modal-title">
                <h3 id="unlock-modal-title" class="font-semibold text-gray-900 text-base mb-1">Mode Lanjutan</h3>
                <p class="text-sm text-gray-500 mb-4">Masukkan password Anda untuk melanjutkan.</p>

                <div>
                    <label for="unlock-password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <input id="unlock-password" type="password"
                           wire:model="unlockPassword"
                           wire:keydown.enter="submitUnlock"
                           placeholder="Password Anda"
                           @error('unlockPassword') aria-invalid="true" aria-describedby="unlock-password-error" @enderror
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none">
                    @error('unlockPassword') <p id="unlock-password-error" role="alert" class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <button type="button" wire:click="$set('showUnlockModal', false)"
                            class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 transition">
                        Batal
                    </button>
                    <button type="button" wire:click="submitUnlock"
                            class="px-4 py-2 text-sm font-medium bg-primary-600 hover:bg-primary-700 text-white rounded-lg transition">
                        Aktifkan
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ─── Edit Modal ─────────────────────────────────────────────────────── --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-sm mx-4 p-6" role="dialog" aria-modal="true" aria-labelledby="edit-daily-input-title">
                <h3 id="edit-daily-input-title" class="font-semibold text-gray-900 text-base mb-1">Edit Data Harian</h3>
                <p class="text-sm text-gray-500 mb-4">
                    {{ \Carbon\Carbon::parse($editingDate)->isoFormat('dddd, D MMMM YYYY') }}
                </p>

                @if ($this->isMonthLocked)
                    <div class="flex items-start gap-2 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 mb-4">
                        @svg('heroicon-o-exclamation-triangle', 'w-4 h-4 text-amber-500 shrink-0 mt-0.5', ['aria-hidden' => 'true'])
                        <p class="text-xs text-amber-700">Periode ini sudah terkunci. Perubahan akan menimpa data yang ada.</p>
                    </div>
                @endif

                <div class="space-y-4">
                    @error('editGeneral')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
                    <div>
                        <label for="edit-n" class="block text-sm font-medium text-gray-700 mb-1">{{ $this->editIsAbsolute ? 'Jumlah' : 'Pembilang (N)' }}</label>
                        <input id="edit-n" type="number" min="0" step="any"
                               wire:model="editN"
                               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none">
                        @error('editN') <p id="edit-n-error" role="alert" class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    @unless ($this->editIsAbsolute)
                    <div>
                        <label for="edit-d" class="block text-sm font-medium text-gray-700 mb-1">Penyebut (D)</label>
                        <input id="edit-d" type="number" min="0" step="any"
                               wire:model="editD"
                               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none">
                        @error('editD') <p id="edit-d-error" role="alert" class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    @endunless

                    @if ($this->isMonthLocked)
                        <div>
                            <label for="edit-reason" class="block text-sm font-medium text-gray-700 mb-1">Alasan Perubahan</label>
                            <textarea id="edit-reason" wire:model="editReason" rows="2"
                                      placeholder="Contoh: Data tanggal 5 salah input oleh petugas, seharusnya N=3 D=10"
                                      class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none resize-none"></textarea>
                            @error('editReason') <p id="edit-reason-error" role="alert" class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    @endif

                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <button type="button" wire:click="closeEdit"
                            class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 transition">
                        Batal
                    </button>
                    <button type="button" wire:click="saveEdit"
                            class="px-4 py-2 text-sm font-medium bg-primary-600 hover:bg-primary-700 text-white rounded-lg transition">
                        Simpan
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($showTimelineModal && $timelinePeriodId)
        <div class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center"
             wire:click.self="closeTimeline">
            <div class="bg-white dark:bg-gray-900 rounded-xl shadow-xl w-full max-w-2xl mx-4 p-6 max-h-[80vh] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="timeline-modal-title">
                <div class="flex items-center justify-between mb-4">
                    <h3 id="timeline-modal-title" class="text-base font-semibold text-gray-800 dark:text-gray-200">Timeline Periode</h3>
                    <button type="button" wire:click="closeTimeline" aria-label="Tutup timeline periode" class="text-gray-400 hover:text-gray-600 transition">
                        <x-heroicon-m-x-mark class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>
                <livewire:admin.period-timeline :submissionPeriodId="$timelinePeriodId"
                                                :key="'timeline-'.$timelinePeriodId" />
            </div>
        </div>
    @endif

    @if($showReopenModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
             wire:click.self="$set('showReopenModal', false)">
            <div class="bg-white dark:bg-gray-900 rounded-xl shadow-xl w-full max-w-sm mx-4 p-6" role="dialog" aria-modal="true" aria-labelledby="reopen-period-title">
                <h3 id="reopen-period-title" class="font-semibold text-gray-900 dark:text-gray-100 text-base mb-1">Buka Kembali Periode</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Periode terkunci akan dibuka selama 48 jam. Wajib isi alasan.</p>

                <div class="space-y-4">
                    <div>
                        <label for="reopen-reason" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Alasan pembukaan periode <span class="text-red-500">*</span>
                        </label>
                        <textarea id="reopen-reason" wire:model="reopenReason" rows="3"
                            placeholder="Contoh: Koreksi data BOR minggu kedua karena ada entry ganda yang baru diketahui"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm focus:ring-primary-500 focus:border-primary-500 px-3 py-2"></textarea>
                        @error('reopenReason') <p id="reopen-reason-error" role="alert" class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="reopen-password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Password</label>
                        <input id="reopen-password" type="password" wire:model="unlockPassword"
                               wire:keydown.enter="confirmUnlock"
                               placeholder="Password Anda"
                               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none">
                        @error('unlockPassword') <p id="reopen-password-error" role="alert" class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <button type="button" wire:click="$set('showReopenModal', false)"
                            class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 transition">
                        Batal
                    </button>
                    <button type="button" wire:click="confirmUnlock"
                            class="px-4 py-2 text-sm font-medium bg-amber-600 hover:bg-amber-700 text-white rounded-lg transition">
                        Buka Periode
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
