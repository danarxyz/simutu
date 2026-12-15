<x-filament-panels::page wire:poll.30000ms="refreshCalendar">
    @php
        // Rupiah dengan pemisah ribuan, supaya angka panjang bisa dicek sebelum disimpan.
        $rupiah = fn ($v): string => is_numeric($v)
            ? 'Rp '.number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2, ',', '.')
            : '';
    @endphp
<div class="space-y-3"
    x-data="{ leaveModal: false, leaveUrl: '', leaveMethod: '' }"
    x-on:show-leave-guard.window="leaveUrl = $event.detail.url ?? ''; leaveMethod = $event.detail.method ?? ''; leaveModal = true">

    {{-- FILAMENT-STYLE SELECT WITH ACTIVE BACKGROUND --}}
    @if(count($userUnits) > 1 && ! $selectedDate)
        <div class="-mt-4">
            <label class="block text-sm font-medium leading-6 text-gray-950 dark:text-white mb-2 ml-1">Unit Kerja Aktif</label>

            <x-filament::dropdown placement="bottom-start" teleport width="full">
                <x-slot name="trigger">
                    {{-- Trigger designed to look EXACTLY like a Filament Select Field --}}
                    <div class="fi-input-wrp flex rounded-lg ring-1 ring-inset ring-gray-300 focus-within:ring-2 focus-within:ring-primary-600 bg-white dark:bg-white/5 transition duration-75">
                        <div class="flex-1 min-w-0">
                            <button type="button" class="flex w-full items-center justify-between px-3 py-2 text-sm text-gray-900 dark:text-white">
                                <span class="truncate font-medium">
                                    {{ collect($userUnits)->firstWhere('id', $selectedUnitId)['label'] ?? 'Pilih Unit' }}
                                </span>
                                <x-filament::icon
                                    icon="heroicon-m-chevron-down"
                                    class="h-5 w-5 text-gray-400 shrink-0 ml-2"
                                />
                            </button>
                        </div>
                    </div>
                </x-slot>

                <x-filament::dropdown.list>
                    @foreach($userUnits as $u)
                        @if($selectedUnitId !== $u['id'])
                            <x-filament::dropdown.list.item
                                wire:click="switchUnit({{ $u['id'] }})"
                                x-on:click="close()"
                                class="py-2.5"
                            >
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-200">
                                    {{ $u['label'] }}
                                </span>
                            </x-filament::dropdown.list.item>
                        @endif
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        </div>
    @endif

    {{-- STATE 1: Kalender --}}
    @if(! $selectedDate)
        @php
            $isPastMonth   = \Carbon\Carbon::parse($currentMonth . '-01')->isPast()
                          && ! \Carbon\Carbon::parse($currentMonth . '-01')->isCurrentMonth();
            $validStatus   = $currentPeriodValidationStatus;
            $progressDone  = $periodProgress['is_complete'] ?? false;
            $filledDays    = $periodProgress['filled_days'] ?? 0;
            $totalDays     = $periodProgress['total_days'] ?? 0;
            $missingDates  = $periodProgress['missing_dates'] ?? [];
            $deadlineHint  = $deadlineHints[0] ?? null;
            $isTargetGraceMonth = (($deadlineHint['context'] ?? null) === 'target');
            $reminderHint = $deadlineHints[0] ?? null;
            $showGraceReminder = $reminderHint && (($reminderHint['context'] ?? 'reminder') === 'reminder');
            $emptyGraceDays = $reminderHint ? ($reminderHint['totalDays'] - $reminderHint['filledDays']) : 0;
            $showUrgentTone = $reminderHint['urgent'] ?? false;
        @endphp

        {{-- Quick actions --}}
        @php
            $todayStr           = today()->format('Y-m-d');
            $todayInMonth       = str_starts_with($todayStr, $currentMonth);
            $todayCalDay        = collect($calendarDays)->firstWhere('date', $todayStr);
            $todayStatus        = $todayCalDay['status'] ?? 'empty';

            $yesterdayStr       = today()->subDay()->format('Y-m-d');
            $yesterdayInMonth   = str_starts_with($yesterdayStr, $currentMonth);
            $yesterdayCalDay    = collect($calendarDays)->firstWhere('date', $yesterdayStr);
            $yesterdayEmpty     = $yesterdayInMonth && ($yesterdayCalDay['status'] ?? '') === 'empty' && $currentPeriodOpen;
        @endphp

        @if($currentPeriodOpen && $todayInMonth && $todayStatus !== 'full')
            <button wire:click="selectDate('{{ $todayStr }}')"
                wire:loading.attr="disabled"
                wire:target="selectDate"
                class="w-full flex items-center justify-between gap-3 px-4 py-4 rounded-2xl bg-primary-600 hover:bg-primary-700 active:bg-primary-800 transition mb-2 disabled:opacity-60 disabled:cursor-not-allowed">
                <div class="text-left">
                    <p class="text-base font-bold text-white mb-0.5">{{ $todayStatus === 'partial' ? 'Lengkapi data mutu hari ini' : 'Catat data mutu hari ini' }}</p>
                    <p class="text-xs font-medium text-primary-100 capitalize leading-tight">{{ today()->isoFormat('dddd, D MMMM YYYY') }}</p>
                </div>
                @svg('heroicon-s-arrow-right', 'w-6 h-6 text-white shrink-0', ['aria-hidden' => 'true'])
            </button>
        @endif

        @if(! $currentPeriodOpen)
            @if (! $unitHasIndicators)
                {{-- Unit belum dikonfigurasi indikator: bukan "terkunci", jadi netral/informasional dan tanpa aksi buntu --}}
                <div class="rounded-lg bg-white border border-gray-200 px-3 py-2.5">
                    <div class="flex items-center gap-2.5">
                        <div class="shrink-0 text-gray-500">
                            @svg('heroicon-s-information-circle', 'w-4 h-4', ['aria-hidden' => 'true'])
                        </div>
                        <p class="min-w-0 text-xs font-semibold text-gray-700">
                            Unit ini belum memiliki indikator
                        </p>
                    </div>
                    <p class="mt-1.5 text-xs leading-relaxed text-gray-600">
                        Hubungi admin untuk mengatur indikator unit ini sebelum data dapat diinput.
                    </p>
                </div>
            @elseif ($currentPeriodPendingRequestId)
                {{-- Informational only, no action required from user right now: stays low-key, blue hue keeps it visually distinct from the urgent/warning family --}}
                <div class="rounded-lg bg-white border border-info-100 px-3 py-2.5">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <div class="shrink-0 text-info-500">
                                @svg('heroicon-s-clock', 'w-4 h-4', ['aria-hidden' => 'true'])
                            </div>
                            <p class="min-w-0 truncate text-xs font-semibold text-gray-700">
                                Pengajuan buka periode sedang diproses
                            </p>
                        </div>
                        <a href="{{ \App\Filament\Unit\Resources\RevisionRequestResource::getUrl('index') }}"
                            class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-info-700 transition hover:bg-info-100 focus:outline-none focus:ring-2 focus:ring-info-500">
                            Lihat Status
                            @svg('heroicon-s-arrow-right', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                        </a>
                    </div>
                </div>
            @elseif ($currentPeriodId)
                {{-- Locked/terlambat = urgent tier per DESIGN.md Validation State Tiers table --}}
                <div class="triage-urgent rounded-lg overflow-hidden px-3 py-2.5">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <div class="shrink-0 text-danger-600">
                                @svg('heroicon-s-lock-closed', 'w-4 h-4', ['aria-hidden' => 'true'])
                            </div>
                            <p class="min-w-0 truncate text-xs font-semibold text-danger-700">
                                {{ $monthLabel }} terkunci
                            </p>
                        </div>
                        <a href="{{ \App\Filament\Unit\Resources\RevisionRequestResource::getUrl('create') . '?period_id=' . $currentPeriodId }}"
                            class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-danger-700 transition hover:bg-danger-100 focus:outline-none focus:ring-2 focus:ring-danger-500">
                            Ajukan Buka Periode
                            @svg('heroicon-s-arrow-right', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                        </a>
                    </div>
                    <p class="mt-1.5 text-xs leading-relaxed text-danger-600">
                        @if($currentPeriodLockedAt)
                            Terkunci sejak {{ $currentPeriodLockedAt }}. Data tidak bisa diubah sampai admin membuka kembali periode ini.
                        @else
                            Data tidak bisa diubah sampai admin membuka kembali periode ini.
                        @endif
                        @if($validStatus === null && $progressDone)
                            Data yang sudah lengkap tetap bisa diajukan untuk validasi di bawah.
                        @endif
                    </p>
                </div>
            @else
                {{-- Unit sudah punya indikator tapi periode belum tersedia (jeda sangat singkat pasca-mapping): jujur, tanpa tombol buntu --}}
                <div class="rounded-lg bg-white border border-gray-200 px-3 py-2.5">
                    <div class="flex items-center gap-2.5">
                        <div class="shrink-0 text-gray-500">
                            @svg('heroicon-s-clock', 'w-4 h-4', ['aria-hidden' => 'true'])
                        </div>
                        <p class="min-w-0 text-xs font-semibold text-gray-700">
                            Periode input sedang disiapkan
                        </p>
                    </div>
                    <p class="mt-1.5 text-xs leading-relaxed text-gray-600">
                        Coba muat ulang halaman ini dalam beberapa saat.
                    </p>
                </div>
            @endif
        @elseif($currentPeriodValidationStatus === 'rejected')
            {{-- Rejected/perlu perbaikan = urgent tier per DESIGN.md Validation State Tiers table --}}
            <div class="triage-urgent rounded-lg overflow-hidden px-3 py-2.5">
                <div class="flex items-start gap-2.5">
                    @svg('heroicon-s-x-circle', 'w-4 h-4 shrink-0 text-danger-600 mt-0.5', ['aria-hidden' => 'true'])
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-danger-700">{{ $monthLabel }} ditolak</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-danger-600">
                            Capaian bulan ini belum dihitung valid. Pilih tanggal untuk memperbaiki input, lalu ajukan validasi ulang.
                        </p>
                    </div>
                </div>
            </div>
        @endif

        <div
            x-data="{ _startX: 0 }"
            x-on:touchstart.passive="_startX = $event.touches[0].clientX"
            x-on:touchend.passive="
                let _dx = $event.changedTouches[0].clientX - _startX;
                if (Math.abs(_dx) > 55) { _dx < 0 ? $wire.nextMonth() : $wire.prevMonth(); }
            "
            class="bg-white rounded-xl border border-gray-200 overflow-hidden ">
            {{-- Header: nav + label + status badge --}}
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 bg-white">
                <button wire:click="prevMonth"
                    wire:loading.attr="disabled"
                    wire:target="prevMonth,nextMonth"
                    class="p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition disabled:opacity-20 disabled:cursor-default">
                    @svg('heroicon-o-chevron-left', 'w-5 h-5', ['aria-hidden' => 'true'])
                </button>

                <div class="flex flex-col items-center gap-1">
                    <span class="font-semibold text-gray-800 capitalize">{{ $monthLabel }}</span>
                    @if (! $currentPeriodOpen && ! $unitHasIndicators)
                        <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">
                            @svg('heroicon-s-information-circle', 'w-3 h-3', ['aria-hidden' => 'true'])
                            BELUM DIKONFIGURASI
                        </span>
                    @elseif (! $currentPeriodOpen)
                        <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">
                            @svg('heroicon-s-lock-closed', 'w-3 h-3', ['aria-hidden' => 'true'])
                            TERKUNCI
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-semibold text-brand-700">
                            @svg('heroicon-s-lock-open', 'w-3 h-3', ['aria-hidden' => 'true'])
                            Terbuka
                        </span>
                    @endif
                </div>

                @php
                    $isFutureMonth = \Illuminate\Support\Carbon::parse($currentMonth . '-01')->addMonth()->isFuture();
                @endphp
                <button
                    wire:click="nextMonth"
                    wire:loading.attr="disabled"
                    wire:target="prevMonth,nextMonth"
                    @if($isFutureMonth) disabled @endif
                    class="p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition disabled:opacity-20 disabled:cursor-default">
                    @svg('heroicon-o-chevron-right', 'w-5 h-5', ['aria-hidden' => 'true'])
                </button>
            </div>

            <div class="relative">
                <div class="grid grid-cols-7 mb-1 px-2 pt-2">
                    @foreach(['Sn','Sl','Rb','Km','Jm','Sb','Mg'] as $h)
                        <div class="text-center text-[10px] text-gray-300">{{ $h }}</div>
                    @endforeach
                </div>

                <div class="grid grid-cols-7 gap-1.5 p-3">
                    @foreach($calendarDays as $day)
                    @if($day === null)
                        <div></div>
                    @else
                        <button
                            wire:click="selectDate('{{ $day['date'] }}')"
                            wire:loading.attr="disabled"
                            wire:target="selectDate,prevMonth,nextMonth"
                            class="min-h-[44px] min-w-[44px] {{ $day['cellClass'] }}"
                            @if($day['disabled']) disabled @endif
                        >
                            {{ $day['is_current_month'] ? $day['day'] : '' }}
                        </button>
                    @endif
                @endforeach
            </div>

                {{-- Loading overlay --}}
                <div wire:loading wire:target="prevMonth,nextMonth" class="absolute inset-0 bg-white/70 flex items-center justify-center rounded-lg">
                    <x-filament::loading-indicator class="w-6 h-6 text-primary-500" />
                </div>
            </div>

            {{-- Legend + progress --}}
            @php
                $calendarFilledDays = collect($calendarDays)->filter(fn($d) => $d['is_current_month'] && ! $d['disabled'] && in_array($d['status'], ['full', 'partial']))->count();
                $totalActiveDays = collect($calendarDays)->filter(fn($d) => $d['is_current_month'] && ! $d['disabled'])->count();
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 border-t border-gray-100 text-xs text-gray-500">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-400 inline-block"></span> Lengkap</span>
                    <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-amber-400 inline-block"></span> Sebagian</span>
                    <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-gray-200 border border-gray-300 inline-block"></span> Belum</span>
                </div>
                @if($totalActiveDays > 0)
                    <span class="font-medium text-gray-600">{{ $calendarFilledDays }} / {{ $totalActiveDays }} hari terisi</span>
                @endif
            </div>
        </div>{{-- end swipe wrapper --}}

        @if($currentPeriodValidationStatus === 'approved')
            <div class="flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs dark:border-emerald-400/20 dark:bg-emerald-500/5">
                <div class="flex min-w-0 items-center gap-2.5 text-emerald-800 dark:text-emerald-300">
                    <x-heroicon-s-check-circle class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <span class="min-w-0 truncate font-semibold">Sudah valid</span>
                </div>
                <span class="shrink-0 rounded-full bg-white px-2 py-1 font-bold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/20">Diverifikasi</span>
            </div>
        @endif

        @if($yesterdayEmpty)
            <button wire:click="selectDate('{{ $yesterdayStr }}')"
                wire:loading.attr="disabled"
                wire:target="selectDate"
                class="triage-attention w-full flex items-center justify-between gap-3 rounded-lg overflow-hidden px-3 py-2.5 text-left transition disabled:cursor-not-allowed disabled:opacity-60">
                <div class="flex min-w-0 items-center gap-2.5 text-gray-700">
                    @svg('heroicon-s-exclamation-circle', 'w-4 h-4 shrink-0 text-warning-700', ['aria-hidden' => 'true'])
                    <div class="min-w-0">
                        <span class="block min-w-0 truncate text-xs font-semibold"><span class="capitalize">{{ today()->subDay()->isoFormat('D MMMM') }}</span> kemarin masih kosong</span>
                        <span class="block min-w-0 truncate text-[11px] text-gray-500">Makin lama kosong, makin sedikit sisa waktu sebelum periode terkunci.</span>
                    </div>
                </div>
                @svg('heroicon-s-arrow-right', 'w-4 h-4 shrink-0 text-gray-400', ['aria-hidden' => 'true'])
            </button>
        @endif

        @if($showGraceReminder)
            <div class="{{ $showUrgentTone ? 'triage-urgent' : 'triage-attention' }} rounded-lg overflow-hidden px-3 py-2.5">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <div class="shrink-0 {{ $showUrgentTone ? 'text-danger-600' : 'text-warning-700' }}">
                            @svg($showUrgentTone ? 'heroicon-s-exclamation-triangle' : 'heroicon-s-clock', 'w-4 h-4', ['aria-hidden' => 'true'])
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs {{ $showUrgentTone ? 'text-danger-700' : 'text-gray-600' }}">
                                <span class="font-semibold {{ $showUrgentTone ? 'text-danger-700' : 'text-gray-800' }}">{{ $reminderHint['prevMonthName'] }}:</span>
                                {{ $emptyGraceDays }} tanggal kosong.
                                @if($reminderHint['daysRemaining'] > 0)
                                    Deadline {{ $reminderHint['deadlineDate'] }}.
                                @else
                                    Ditutup setelah hari ini.
                                @endif
                            </p>
                            <p class="mt-1 text-xs {{ $showUrgentTone ? 'text-danger-600' : 'text-gray-500' }}">
                                @if($reminderHint['daysRemaining'] > 0)
                                    Setelah itu, tanggal kosong tidak bisa diisi lagi dan tidak dihitung dalam capaian bulanan.
                                @else
                                    Tanggal kosong akan terkunci dan tidak dihitung dalam capaian bulanan.
                                @endif
                            </p>
                        </div>
                    </div>
                    <button wire:click="goToDeadlineMonth('{{ $reminderHint['targetMonth'] }}')"
                        wire:loading.attr="disabled"
                        wire:target="goToDeadlineMonth"
                        class="inline-flex min-h-[36px] shrink-0 items-center rounded-lg px-2.5 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-50 {{ $showUrgentTone ? 'text-danger-700 hover:bg-danger-100' : 'text-primary-600 hover:bg-primary-50' }} focus:outline-none focus:ring-2 focus:ring-primary-500">
                        Lihat
                    </button>
                </div>
            </div>
        @endif

        @if($isPastMonth && $currentPeriodId && $validStatus !== 'approved')
            <div class="rounded-lg border {{ $progressDone ? 'border-emerald-200 bg-emerald-50' : 'border-gray-200 bg-gray-50' }} px-3 py-2.5 ">
                <div class="flex items-center justify-between gap-3">
                    <p class="min-w-0 truncate text-xs font-semibold {{ $progressDone ? 'text-emerald-800' : 'text-gray-700' }}">
                        {{ $monthLabel }}: {{ $filledDays }} / {{ $totalDays }} hari lengkap untuk diajukan
                    </p>

                    @if($validStatus === null && $progressDone)
                        <button
                            wire:click="confirmSubmitValidation"
                            wire:loading.attr="disabled"
                            wire:target="confirmSubmitValidation"
                            class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-lg bg-primary-600 px-2.5 text-xs font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50">
                            @svg('heroicon-s-paper-airplane', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                            Ajukan Validasi
                        </button>
                    @elseif($validStatus === 'pending')
                        <span class="inline-flex min-h-[28px] shrink-0 items-center gap-1.5 rounded-full bg-amber-100 px-2.5 text-xs font-semibold text-amber-800">
                            @svg('heroicon-s-clock', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                            Menunggu
                        </span>
                    @elseif($validStatus === 'rejected')
                        <button
                            wire:click="confirmSubmitValidation"
                            wire:loading.attr="disabled"
                            wire:target="confirmSubmitValidation"
                            class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-lg bg-primary-600 px-2.5 text-xs font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50">
                            @svg('heroicon-s-arrow-path', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                            Ajukan Ulang Validasi
                        </button>
                    @endif
                </div>

                @if($validStatus === 'pending')
                    <p class="mt-1.5 text-xs leading-relaxed text-gray-500">
                        Sedang ditinjau oleh penanggung jawab unit. Sistem sedang memproses notifikasi WhatsApp; hasil validasi akan muncul otomatis di halaman ini.
                    </p>
                    @if($currentPeriodWaNotificationStatus)
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                            <span class="text-gray-500">Notifikasi manager</span>
                            <span @class([
                                'inline-flex items-center rounded-md px-2 py-0.5 font-medium',
                                'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/20' => $currentPeriodWaNotificationStatus['color'] === 'success',
                                'bg-red-50 text-red-700 ring-1 ring-red-600/20' => $currentPeriodWaNotificationStatus['color'] === 'danger',
                                'bg-sky-50 text-sky-700 ring-1 ring-sky-600/20' => $currentPeriodWaNotificationStatus['color'] === 'info',
                                'bg-gray-50 text-gray-600 ring-1 ring-gray-500/20' => $currentPeriodWaNotificationStatus['color'] === 'gray',
                                'bg-amber-50 text-amber-700 ring-1 ring-amber-600/20' => $currentPeriodWaNotificationStatus['color'] === 'warning',
                            ])>
                                {{ $currentPeriodWaNotificationStatus['label'] }}
                            </span>
                            <span class="text-gray-500">{{ $currentPeriodWaNotificationStatus['description'] }}</span>
                        </div>
                    @endif
                @endif

                @if(! $progressDone && count($missingDates) > 0)
                    <p class="mt-1.5 truncate text-xs text-gray-500">
                        @if(count($missingDates) <= 5)
                            Kosong: {{ collect($missingDates)->map(fn ($d) => \Carbon\Carbon::parse($d)->translatedFormat('j M'))->implode(', ') }}
                        @else
                            Masih ada {{ count($missingDates) }} hari yang bisa dilengkapi.
                        @endif
                    </p>
                @endif

                @if($isTargetGraceMonth)
                    <p class="mt-1.5 truncate text-xs text-primary-600">
                        Bisa dilengkapi sampai {{ $deadlineHint['deadlineDate'] }}.
                    </p>
                @endif
            </div>
        @endif

        @if($currentPeriodValidationStatus === 'rejected')
            @if(count($rejectedIndicators) > 0)
                <div class="space-y-2">
                    @foreach($rejectedIndicators as $ri)
                        <button
                            type="button"
                            wire:click="navigateToRejected({{ $ri['mapping_id'] ?? 'null' }}, '{{ $ri['date'] ?? '' }}')"
                            class="triage-urgent w-full rounded-lg overflow-hidden px-3 py-2.5 text-left transition">
                            <div class="flex items-center justify-between gap-2">
                                <p class="min-w-0 truncate text-xs font-semibold text-danger-700">{{ $ri['judul'] }}</p>
                                @svg('heroicon-o-arrow-right', 'w-3.5 h-3.5 shrink-0 text-danger-600', ['aria-hidden' => 'true'])
                            </div>
                            <p class="mt-0.5 line-clamp-2 text-xs leading-relaxed text-gray-600">{{ strip_tags($ri['note']) }}</p>
                        </button>
                    @endforeach
                </div>
            @elseif($currentPeriodRejectionNote)
                <p class="triage-urgent rounded-lg overflow-hidden px-3 py-2.5 text-xs leading-relaxed text-danger-700">
                    {{ strip_tags($currentPeriodRejectionNote) }}
                </p>
            @endif
        @endif

        {{-- Swipe hint with animated indicator --}}
        <div class="flex items-center justify-center gap-2 mt-4 px-4 text-sm text-gray-400"
            x-data="{ dismissed: localStorage.getItem('simutu_swipe_hint_seen') === '1' }"
            x-show="!dismissed"
            x-transition:leave="transition ease-out duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-init="setTimeout(() => { dismissed = true; localStorage.setItem('simutu_swipe_hint_seen', '1') }, 8000)">
            @svg('heroicon-o-chevron-left', 'w-4 h-4 animate-pulse', ['aria-hidden' => 'true'])
            <span>Geser kiri/kanan untuk ganti bulan</span>
            @svg('heroicon-o-chevron-right', 'w-4 h-4 animate-pulse', ['aria-hidden' => 'true'])
        </div>
        <div class="flex items-center justify-center gap-1.5 mt-4 px-4 text-sm font-medium text-gray-600"
            x-data="{ dismissed: localStorage.getItem('simutu_swipe_hint_seen') === '1' }"
            x-show="dismissed">
            @svg('heroicon-o-hand-raised', 'w-4 h-4 shrink-0 text-gray-400', ['aria-hidden' => 'true'])
            <span>
                @if($currentPeriodOpen && $currentPeriodValidationStatus !== 'approved')
                    Ketuk tanggal untuk isi data · geser kiri/kanan ganti bulan
                @else
                    Ketuk tanggal untuk lihat data · geser kiri/kanan ganti bulan
                @endif
            </span>
        </div>

    {{-- STATE 2: List indikator --}}
    @elseif(! $selectedMappingId)
        <div class="space-y-3">
            {{-- Breadcrumb --}}
            <div class="space-y-2">
                <button wire:click="backToCalendar"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 active:bg-amber-700 text-white font-medium text-sm transition">
                    @svg('heroicon-s-arrow-left', 'w-4 h-4', ['aria-hidden' => 'true'])
                    Kembali ke Kalender
                </button>
                <nav class="flex items-center gap-1 text-sm text-gray-400 flex-wrap min-w-0 px-1">
                    <button wire:click="backToCalendar" class="hover:text-primary-600 hover:underline transition">Kalender</button>
                    @svg('heroicon-s-chevron-right', 'w-3.5 h-3.5 shrink-0', ['aria-hidden' => 'true'])
                    <span class="text-gray-800 font-semibold capitalize">Daftar Indikator, {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('dddd D MMMM YYYY') }}</span>
                </nav>
            </div>

            @if(! $currentPeriodOpen)
                @if (! $unitHasIndicators)
                    <div class="rounded-lg bg-white border border-gray-200 px-4 py-3">
                        <div class="flex items-start gap-2">
                            @svg('heroicon-s-information-circle', 'w-4 h-4 shrink-0 text-gray-500 mt-0.5', ['aria-hidden' => 'true'])
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-700">Unit ini belum memiliki indikator, input tidak tersedia.</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-gray-600">
                                    Hubungi admin untuk mengatur indikator unit ini sebelum data dapat diinput.
                                </p>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="triage-urgent rounded-lg overflow-hidden px-4 py-3">
                        <div class="flex items-start gap-2">
                            @svg('heroicon-s-lock-closed', 'w-4 h-4 shrink-0 text-danger-600 mt-0.5', ['aria-hidden' => 'true'])
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-danger-700">Periode ini terkunci, input tidak tersedia.</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-danger-600">
                                    Data tidak bisa diubah sampai admin membuka kembali periode ini. Ajukan buka periode dari halaman kalender bila perlu koreksi.
                                </p>
                            </div>
                        </div>
                    </div>
                @endif
            @endif

            {{-- Filter tabs --}}
            <div x-data="{ filter: 'semua' }" class="space-y-3">
                <div class="flex gap-1.5 bg-gray-100 rounded-xl p-1">
                    <button @click="filter = 'semua'" :class="filter === 'semua' ? 'bg-white text-gray-800 font-semibold' : 'text-gray-500'"
                        class="flex-1 text-xs py-2 px-3 rounded-lg transition">Semua</button>
                    <button @click="filter = 'belum'" :class="filter === 'belum' ? 'bg-white text-gray-800 font-semibold' : 'text-gray-500'"
                        class="flex-1 text-xs py-2 px-3 rounded-lg transition">Belum Diisi</button>
                    <button @click="filter = 'sudah'" :class="filter === 'sudah' ? 'bg-white text-gray-800 font-semibold' : 'text-gray-500'"
                        class="flex-1 text-xs py-2 px-3 rounded-lg transition">Sudah Diisi</button>
                </div>

            @forelse($inputs as $mappingId => $input)
                @php
                    $isAbsolute  = $input['is_absolute'] ?? false;
                    $hasEntry    = $isAbsolute ? $input['n'] !== '' : ($input['n'] !== '' || $input['d'] !== '');
                    $isNoPatient = ! $isAbsolute && ($input['no_patient'] ?? false);
                    $capaianFmt  = $input['capaian'] !== null
                        ? ($input['capaian_label'] ?? '-')
                        : ($isNoPatient ? '0 / 0' : '-');
                    $targetFmt  = ($input['target_label'] ?? '-') !== '-' ? $input['target_label'] : null;
                    $filledAttr = ($hasEntry || $isNoPatient) ? 'true' : 'false';
                    $statusLabel = match (true) {
                        $isNoPatient => 'Tidak ada pasien',
                        $hasEntry => 'Sudah diisi',
                        default => 'Belum diisi',
                    };
                    $statusClass = match (true) {
                        $isNoPatient => 'bg-amber-50 text-amber-700 border-amber-200',
                        $hasEntry => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        default => 'bg-gray-50 text-gray-600 border-gray-200',
                    };
                @endphp
                <button
                    x-show="filter === 'semua' || (filter === 'sudah' && {{ $filledAttr }}) || (filter === 'belum' && !{{ $filledAttr }})"
                    x-cloak
                    @if($currentPeriodOpen) wire:click="selectMapping({{ $mappingId }})" @else disabled @endif
                    class="w-full text-left bg-white rounded-xl border border-gray-200 px-4 py-3 transition {{ $currentPeriodOpen ? 'hover:border-primary-200 hover:bg-gray-50' : 'opacity-60 cursor-not-allowed' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex items-center gap-2">
                                <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide">{{ $input['unit'] }}</span>
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $statusClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </div>
                            <p class="text-sm font-semibold text-gray-800 leading-snug">{{ $input['judul'] }}</p>
                            @if ($targetFmt)
                                <p class="mt-1 text-xs text-gray-500">Target: <span class="font-semibold text-gray-700">{{ $targetFmt }}</span></p>
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <div class="text-right">
                                <p class="text-base font-bold leading-none {{ $isNoPatient ? 'text-amber-600' : ($input['status'] === 'Tercapai' ? 'text-emerald-600' : ($input['status'] === 'Tidak Tercapai' ? 'text-red-600' : 'text-gray-700')) }}">
                                    {{ $capaianFmt }}
                                </p>
                                @if($hasEntry && ! $isNoPatient && ! $isAbsolute)
                                    <p class="mt-1 text-[10px] font-medium text-gray-400">{{ ($input['boleh_lebih'] ?? false) ? $rupiah($input['n']).' / '.$rupiah($input['d']) : ($input['n'] ?: '0').' / '.($input['d'] ?: '0') }}</p>
                                @endif
                            </div>
                            @if($currentPeriodOpen)
                                @svg('heroicon-o-chevron-right', 'w-5 h-5 text-gray-400', ['aria-hidden' => 'true'])
                            @endif
                        </div>
                    </div>
                </button>
            @empty
                <p class="text-center py-12 text-gray-400 text-sm">Tidak ada indikator untuk unit Anda.</p>
            @endforelse
            </div>
        </div>

    {{-- STATE 3: Form satu indikator --}}
    @else
        @php
            $input       = $inputs[$selectedMappingId];
            $isAbsolute  = (bool)($input['is_absolute'] ?? false);
            $isNoPatient = ! $isAbsolute && (bool)($input['no_patient'] ?? false);
            $hasN        = ($input['n'] ?? '') !== '';
            $hasD        = ($input['d'] ?? '') !== '';
            $hasRequiredInput = $isAbsolute ? $hasN : ($isNoPatient || ($hasN && $hasD));
            $canSubmit   = $hasRequiredInput && $currentPeriodOpen && $currentPeriodValidationStatus !== 'approved';
            $capaianFmt  = $input['capaian'] !== null ? ($input['capaian_label'] ?? null) : null;
            $targetFmt   = ($input['target_label'] ?? '-') !== '-' ? $input['target_label'] : null;

            // Orientation awareness: posisi indikator saat ini dalam urutan input
            $mappingIds        = array_keys($inputs);
            $currentIndex      = array_search($selectedMappingId, $mappingIds, true);
            $currentStepNumber = $currentIndex !== false ? $currentIndex + 1 : 1;
            $totalIndicators   = count($mappingIds);
        @endphp
        <div class="space-y-4">
            {{-- Breadcrumb --}}
            <div class="space-y-2">
                <button
                    x-on:click="($wire.isDirty || $wire.$dirty('inputs') || $wire.showConfirmModal) ? $dispatch('show-leave-guard', { url: '', method: 'backToIndicators' }) : $wire.backToIndicators()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 active:bg-amber-700 text-white font-medium text-sm transition">
                    @svg('heroicon-s-arrow-left', 'w-4 h-4', ['aria-hidden' => 'true'])
                    Kembali ke Daftar Indikator
                </button>
                <nav class="flex items-center gap-1 text-sm text-gray-400 flex-wrap min-w-0 px-1">
                    <button wire:click="backToCalendar" class="hover:text-primary-600 hover:underline transition">Kalender</button>
                    @svg('heroicon-s-chevron-right', 'w-3.5 h-3.5 shrink-0', ['aria-hidden' => 'true'])
                    <button wire:click="backToIndicatorList" class="hover:text-primary-600 hover:underline transition">Daftar Indikator, {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('D MMM YYYY') }}</button>
                    @svg('heroicon-s-chevron-right', 'w-3.5 h-3.5 shrink-0', ['aria-hidden' => 'true'])
                    <span class="text-gray-800 font-semibold truncate">Input Data</span>
                </nav>
            </div>

            {{-- Indicator title dengan progress indicator --}}
            <div
                x-data="{ highlight: false }"
                x-init="$watch(() => $wire.selectedMappingId, (next, prev) => { if (next && next !== prev) { highlight = true; setTimeout(() => highlight = false, 1200) } })"
                :class="highlight && 'transition-colors duration-700 ease-out'"
                class="rounded-lg px-2 py-1 -mx-2"
            >
                <div class="flex items-center justify-between gap-3 mb-0.5">
                    <p class="text-xs text-gray-400 uppercase tracking-wide">{{ $input['unit'] }}</p>
                    <span class="text-xs font-semibold text-gray-400 tabular-nums">
                        Indikator
                        <span class="text-gray-900">{{ $currentStepNumber }}</span>
                        / {{ $totalIndicators }}
                    </span>
                </div>
                <h2
                    :class="highlight ? 'bg-amber-100' : ''"
                    class="block rounded text-base font-semibold text-gray-900 leading-snug transition-colors duration-700 ease-out px-1 -mx-1"
                >{{ $input['judul'] }}</h2>
            </div>

            {{-- Capaian card — PHP static, tampil setelah save --}}
            @if ($capaianFmt || $targetFmt)
                <div class="bg-white rounded-xl border border-gray-200 p-4 ">
                    <p class="text-xs text-gray-400 uppercase tracking-wide mb-2">Capaian Hari Ini</p>
                    <div class="flex items-end justify-between gap-3">
                        <div>
                            <span class="text-2xl font-bold {{ $input['status'] === 'Tercapai' ? 'text-emerald-600' : ($input['status'] === 'Tidak Tercapai' ? 'text-red-600' : 'text-gray-400') }}">
                                {{ $capaianFmt ?? '-' }}
                            </span>
                            @if ($targetFmt)
                                <span class="ml-2 text-xs text-gray-400">Target {{ $targetFmt }}</span>
                            @endif
                        </div>
                        @if ($input['status'])
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold
                                {{ $input['status'] === 'Tercapai' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">
                                {{ $input['status'] }}
                            </span>
                        @endif
                    </div>
                </div>
            @endif

            {{-- No-patient toggle. Indikator hitungan tidak punya penyebut:
                 0 kejadian adalah hasil yang sah, bukan "tidak ada pasien". --}}
            @unless ($isAbsolute || ($input['boleh_lebih'] ?? false))
            <button type="button"
                wire:click="toggleNoPatient({{ $selectedMappingId }})"
                wire:loading.attr="disabled"
                wire:target="toggleNoPatient({{ $selectedMappingId }})"
                role="switch"
                aria-checked="{{ $isNoPatient ? 'true' : 'false' }}"
                aria-label="Tandai tidak ada pasien untuk hari ini"
                class="w-full flex items-center justify-between gap-4 px-5 py-4 rounded-2xl border-2 transition text-left disabled:opacity-60
                    {{ $isNoPatient ? 'border-amber-300 bg-amber-50' : 'border-gray-200 bg-white hover:border-amber-200 hover:bg-amber-50' }}">
                <div>
                    <p class="text-sm font-semibold {{ $isNoPatient ? 'text-amber-800' : 'text-gray-700' }}">Tidak Ada Pasien Hari Ini</p>
                    <p class="text-xs mt-0.5 {{ $isNoPatient ? 'text-amber-500' : 'text-gray-400' }}">Hari ini tidak ada pasien yang relevan untuk indikator ini</p>
                    @if($isNoPatient)
                        <p class="text-xs mt-1 text-amber-600 flex items-center gap-1">
                            @svg('heroicon-o-information-circle', 'w-3.5 h-3.5 shrink-0', ['aria-hidden' => 'true'])
                            Data hari ini tidak dihitung dalam capaian bulanan
                        </p>
                    @endif
                </div>
                <div class="relative shrink-0">
                    <div class="w-12 h-6 rounded-full transition {{ $isNoPatient ? 'bg-amber-500' : 'bg-gray-200' }}"></div>
                    <div class="absolute top-1 left-1 w-4 h-4 bg-white rounded-full shadow transition-transform {{ $isNoPatient ? 'translate-x-6' : '' }}"></div>
                </div>
            </button>
            @endunless

            {{-- Profil indikator dibaca di layar yang sama dengan tempat angkanya
                 diisi, supaya definisi dan kriteria tidak ditafsirkan berbeda antar unit. --}}
            @php $profil = $this->profilIndikator; @endphp
            @if ($profil)
                <div x-data="{ open: false }" class="bg-white rounded-xl border border-gray-200 ">
                    <button type="button" x-on:click="open = ! open" :aria-expanded="open"
                        class="flex w-full items-center justify-between gap-3 p-4 text-left">
                        <span class="text-sm font-semibold text-gray-700">Profil Indikator</span>
                        <span class="text-xs text-gray-400" x-text="open ? 'Tutup' : 'Lihat definisi dan kriteria'"></span>
                    </button>
                    <div x-show="open" x-cloak class="space-y-3 border-t border-gray-100 p-4 text-sm">
                        @foreach ([
                            'Definisi Operasional' => $profil['definisi_operasional'],
                            'Pembilang (Numerator)' => $profil['numerator'],
                            'Penyebut (Denumerator)' => $profil['denominator'],
                            'Kriteria Inklusi' => $profil['kriteria_inklusi'],
                            'Kriteria Eksklusi' => $profil['kriteria_eksklusi'],
                            'Sumber Data' => $profil['sumber_data'],
                        ] as $label => $value)
                            @if (filled(trim(strip_tags((string) $value))))
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $label }}</p>
                                    <div class="mt-0.5 text-gray-700 [&_ol]:list-decimal [&_ul]:list-disc [&_ol]:pl-5 [&_ul]:pl-5">{!! $value !!}</div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- N/D + notes --}}
            @if (! $isNoPatient)
                <div class="bg-white rounded-xl border border-gray-200 p-4 space-y-3 ">
                    <div class="grid {{ $isAbsolute || ($input['boleh_lebih'] ?? false) ? 'grid-cols-1' : 'grid-cols-2' }} gap-4">
                        <div>
                            <div class="mb-2 flex items-center gap-1.5">
                                <label for="input-n-{{ $selectedMappingId }}" class="block text-sm font-semibold text-gray-600">{{ $isAbsolute ? 'Jumlah' . ($input['satuan_suffix'] ?? '') : 'Pembilang (N = Numerator)' }}</label>
                                @if ($isAbsolute)
                                <button type="button" data-input-hint="jumlah" aria-label="Penjelasan jumlah"
                                    x-tooltip="{ content: @js('Dihitung sebagai jumlah, bukan persentase. Isi 0 bila tidak ada kejadian.'), theme: $store.theme }"
                                    class="inline-flex size-5 items-center justify-center rounded-full text-gray-400 hover:text-gray-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">
                                    @svg('heroicon-o-information-circle', 'size-4', ['aria-hidden' => 'true'])
                                </button>
                                @else
                                <button type="button" data-input-hint="pembilang" aria-label="Penjelasan pembilang"
                                    x-tooltip="{ content: @js(($input['boleh_lebih'] ?? false) ? 'Boleh lebih besar dari penyebut.' : 'Jumlah yang memenuhi standar. Tidak boleh lebih besar dari penyebut.'), theme: $store.theme }"
                                    class="inline-flex size-5 items-center justify-center rounded-full text-gray-400 hover:text-gray-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">
                                    @svg('heroicon-o-information-circle', 'size-4', ['aria-hidden' => 'true'])
                                </button>
                                @endif
                            </div>
                            <input type="number" min="0" step="any" inputmode="decimal"
                                id="input-n-{{ $selectedMappingId }}"
                                wire:model.live.debounce.500ms="inputs.{{ $selectedMappingId }}.n"
                                data-draft-field="n_{{ $selectedMappingId }}"
                                @if($input['error'] ?? '') aria-invalid="true" aria-describedby="input-error-{{ $selectedMappingId }}" @endif
                                onwheel="this.blur()" onkeydown="return !['e','E','+','-'].includes(event.key)"
                                class="w-full rounded-xl border-2 p-4 text-lg font-bold placeholder:text-gray-300 focus:ring-0 focus:outline-2 focus:outline-offset-2 focus:outline-primary-500 transition
                                    {{ ($input['error'] ?? '') ? 'border-red-400 focus:border-red-500' : 'border-gray-200 focus:border-primary-500' }}"
                                placeholder="-">
                            @if (($input['boleh_lebih'] ?? false) && is_numeric($input['n'] ?? null))
                                <p class="mt-1.5 text-sm font-semibold tabular-nums text-gray-600" data-rupiah="n">{{ $rupiah($input['n']) }}</p>
                            @endif
                        </div>
                        @unless ($isAbsolute)
                        <div>
                            <div class="mb-2 flex items-center gap-1.5">
                                <label for="input-d-{{ $selectedMappingId }}" class="block text-sm font-semibold text-gray-600">Penyebut (D = Denumerator)</label>
                                <button type="button" data-input-hint="penyebut" aria-label="Penjelasan penyebut"
                                    x-tooltip="{ content: @js('Jumlah seluruh pasien yang relevan. Capaian dihitung otomatis.'), theme: $store.theme }"
                                    class="inline-flex size-5 items-center justify-center rounded-full text-gray-400 hover:text-gray-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">
                                    @svg('heroicon-o-information-circle', 'size-4', ['aria-hidden' => 'true'])
                                </button>
                            </div>
                            <input type="number" min="0" step="any" inputmode="decimal"
                                id="input-d-{{ $selectedMappingId }}"
                                wire:model.live.debounce.500ms="inputs.{{ $selectedMappingId }}.d"
                                data-draft-field="d_{{ $selectedMappingId }}"
                                @if($input['error'] ?? '') aria-invalid="true" aria-describedby="input-error-{{ $selectedMappingId }}" @endif
                                onwheel="this.blur()" onkeydown="return !['e','E','+','-'].includes(event.key)"
                                class="w-full rounded-xl border-2 p-4 text-lg font-bold placeholder:text-gray-300 focus:ring-0 focus:outline-2 focus:outline-offset-2 focus:outline-primary-500 transition
                                    {{ ($input['error'] ?? '') ? 'border-red-400 focus:border-red-500' : 'border-gray-200 focus:border-primary-500' }}"
                                placeholder="-">
                            @if (($input['boleh_lebih'] ?? false) && is_numeric($input['d'] ?? null))
                                <p class="mt-1.5 text-sm font-semibold tabular-nums text-gray-600" data-rupiah="d">{{ $rupiah($input['d']) }}</p>
                            @endif
                        </div>
                        @endunless
                    </div>
                    @if ($input['error'] ?? '')
                        <div id="input-error-{{ $selectedMappingId }}" role="alert" class="rounded-xl bg-red-50 border border-red-200 p-3 space-y-1">
                            <p class="text-xs text-red-700 font-semibold flex items-center gap-1">
                                @svg('heroicon-s-exclamation-circle', 'w-3.5 h-3.5 shrink-0', ['aria-hidden' => 'true'])
                                {{ $input['error'] }}
                            </p>
                            <p class="text-xs text-red-600 pl-[18px]">
                                @if(str_starts_with($input['error'], 'Penyebut'))
                                    Isi angka positif di kolom Penyebut (D), atau aktifkan "Tidak Ada Pasien" jika memang tidak ada kasus.
                                @elseif(str_starts_with($input['error'], 'Pembilang'))
                                    Pastikan Pembilang (N) tidak melebihi Penyebut (D) dan berupa angka valid.
                                @else
                                    Periksa kembali angka yang dimasukkan, atau aktifkan "Tidak Ada Pasien" jika hari ini tidak ada kasus.
                                @endif
                            </p>
                        </div>
                    @endif
                    <div>
                        <label for="input-notes-{{ $selectedMappingId }}" class="block text-sm font-semibold text-gray-600 mb-2">Catatan (opsional)</label>
                        <textarea id="input-notes-{{ $selectedMappingId }}" wire:model="inputs.{{ $selectedMappingId }}.notes" rows="2"
                            class="w-full rounded-xl border-2 border-gray-200 p-4 text-sm focus:border-primary-500 focus:ring-0 focus:outline-2 focus:outline-offset-2 focus:outline-primary-500 transition "
                            placeholder="Tambahkan keterangan jika diperlukan..."></textarea>
                    </div>
                </div>
            @endif

            <button type="button"
                x-on:click="$wire.requestConfirm({{ $selectedMappingId }}, document.getElementById('input-n-{{ $selectedMappingId }}')?.value ?? null, document.getElementById('input-d-{{ $selectedMappingId }}')?.value ?? null)"
                wire:loading.attr="disabled"
                wire:target="requestConfirm"
                @disabled(! $canSubmit)
                class="w-full bg-primary-600 hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed text-white font-medium rounded-xl py-3 text-sm transition ">
                <span wire:loading.remove wire:target="requestConfirm">
                    {{ $isNoPatient ? 'Simpan, Tidak Ada Pasien' : 'Simpan Data' }}
                </span>
                <span wire:loading wire:target="requestConfirm">Memproses...</span>
            </button>
            @unless($hasRequiredInput)
                <p class="text-center text-xs text-gray-500 -mt-2">{{ $isAbsolute ? 'Isi jumlahnya dulu. Gunakan 0 bila tidak ada kejadian.' : 'Isi Pembilang dan Penyebut dulu, atau aktifkan "Tidak Ada Pasien".' }}</p>
            @endunless
        </div>
    @endif

    {{-- Confirmation Modal --}}
    @if ($showConfirmModal && $pendingMappingId !== null)
        @php
            $pi          = $inputs[$pendingMappingId];
            $piAbsolute  = (bool)($pi['is_absolute'] ?? false);
            $piSatuan    = \App\Enums\SatuanPengukur::fromNullable($pi['satuan'] ?? null);
            $piNoPatient = ! $piAbsolute && (bool)($pi['no_patient'] ?? false);
            $piN         = $pi['n'] ?? '0';
            $piD         = $pi['d'] ?? '0';
            $piDate      = \Carbon\Carbon::parse($selectedDate)->isoFormat('dddd, D MMMM YYYY');
            $piDVal      = (float) $piD;
            $piCapaian   = $piNoPatient
                ? null
                : $piSatuan->hitung((float) $piN, $piDVal);
            $piCapaianFmt = $piCapaian !== null ? $piSatuan->format($piCapaian) : null;
            $piTarget    = $pi['target'] ?? null;
            $piTargetFmt = ($pi['target_label'] ?? '-') !== '-' ? $pi['target_label'] : null;
            $piStatus = null;
            if ($piCapaian !== null && $piTarget !== null) {
                $piStatus = $pi['target_type'] === 'minimize'
                    ? ($piCapaian <= (float) $piTarget ? 'Tercapai' : 'Tidak Tercapai')
                    : ($piCapaian >= (float) $piTarget ? 'Tercapai' : 'Tidak Tercapai');
            }
            $mappingIds = array_keys($inputs);
            $currentMappingIndex = array_search($pendingMappingId, $mappingIds, true);
            $hasNextMapping = $currentMappingIndex !== false && isset($mappingIds[$currentMappingIndex + 1]);
            $nextMappingId = $hasNextMapping ? $mappingIds[$currentMappingIndex + 1] : null;
            $nextJudul     = $nextMappingId !== null ? $inputs[$nextMappingId]['judul'] : null;
            $nextStepNumber = $hasNextMapping ? $currentMappingIndex + 2 : null;
            $totalSteps    = count($mappingIds);
        @endphp
        <div
            x-data="{ open: false }"
            x-init="$nextTick(() => open = true)"
            x-show="open"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-out duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-on:keydown.escape.window="open = false; setTimeout(() => $wire.set('showConfirmModal', false), 100)"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] bg-black/40 backdrop-blur-sm">
            <div
                x-show="open"
                role="dialog"
                aria-modal="true"
                aria-labelledby="confirm-input-title-{{ $pendingMappingId }}"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-3"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-out duration-100"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 translate-y-2"
                class="relative bg-white rounded-2xl shadow-2xl w-full sm:max-w-sm flex flex-col max-h-[85dvh]">

                {{-- Scrollable content --}}
                <div class="overflow-y-auto flex-1 p-6 space-y-4">
                    {{-- Header --}}
                    <div>
                        <p id="confirm-input-title-{{ $pendingMappingId }}" class="text-sm font-semibold text-gray-900 leading-snug">{{ $pi['judul'] }}</p>
                        <p class="text-xs text-gray-400 mt-1">{{ $pi['unit'] }} · {{ $piDate }}</p>
                    </div>

                    {{-- N/D atau No Patient --}}
                    <div class="rounded-xl border-2 {{ $piNoPatient ? 'border-amber-200 bg-amber-50' : 'border-gray-100 bg-gray-50' }} px-4 py-3">
                        @if ($piNoPatient)
                            <p class="text-sm font-semibold text-amber-700">Tidak Ada Pasien</p>
                            <p class="text-xs text-amber-500 mt-0.5">N=0, D=0 · Tidak ikut perhitungan</p>
                        @else
                            <div class="flex gap-4 {{ ($pi['boleh_lebih'] ?? false) ? 'flex-col items-start' : 'items-center' }}">
                                <div>
                                    <p class="text-xs text-gray-500">{{ $piAbsolute ? 'Jumlah' : 'Pembilang' }}</p>
                                    <p class="text-2xl font-bold tabular-nums text-gray-800">{{ ($pi['boleh_lebih'] ?? false) ? $rupiah($piN) : $piN }}</p>
                                </div>
                                @unless ($piAbsolute)
                                @unless ($pi['boleh_lebih'] ?? false)
                                    <div class="text-gray-300 text-2xl font-light">/</div>
                                @endunless
                                <div>
                                    <p class="text-xs text-gray-500">Penyebut</p>
                                    <p class="text-2xl font-bold tabular-nums text-gray-800">{{ ($pi['boleh_lebih'] ?? false) ? $rupiah($piD) : $piD }}</p>
                                </div>
                                @endunless
                                @if ($piCapaianFmt)
                                    <div class="ml-auto text-right">
                                        <p class="text-xs text-gray-400">Capaian</p>
                                        <p class="text-2xl font-bold {{ $piStatus === 'Tercapai' ? 'text-emerald-600' : ($piStatus === 'Tidak Tercapai' ? 'text-red-600' : 'text-gray-800') }}">
                                            {{ $piCapaianFmt }}
                                        </p>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- Target + status --}}
                    @if ($piTargetFmt)
                        <div class="flex items-center justify-between">
                            <span class="text-xs text-gray-400">Target: <span class="font-semibold text-gray-600">{{ $piTargetFmt }}</span></span>
                            @if ($piStatus)
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold
                                    {{ $piStatus === 'Tercapai' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">
                                    {{ $piStatus }}
                                </span>
                            @endif
                        </div>
                    @endif

                    {{-- Notes --}}
                    @if (!empty($pi['notes']))
                        <p class="text-xs text-gray-500 italic">"{{ $pi['notes'] }}"</p>
                    @endif
                </div>

                {{-- Sticky buttons --}}
                <div class="grid grid-cols-2 gap-3 p-4 border-t border-gray-100">
                    <button type="button"
                        x-on:click="open = false; setTimeout(() => $wire.set('showConfirmModal', false), 100)"
                        class="rounded-xl border-2 border-gray-200 py-2.5 text-sm font-medium text-gray-600 hover:bg-gray-50 transition">
                        Batal
                    </button>
                    <button type="button"
                        x-on:click="open = false; $wire.call('saveOne')"
                        wire:loading.attr="disabled"
                        wire:target="saveOne"
                        class="rounded-xl border-2 border-primary-200 bg-white hover:bg-primary-50 disabled:opacity-60 py-2.5 text-sm font-semibold text-primary-700 transition">
                        <span wire:loading.remove wire:target="saveOne">Simpan</span>
                        <span wire:loading wire:target="saveOne">Menyimpan...</span>
                    </button>
                    @if ($hasNextMapping)
                        <button type="button"
                            x-on:click="open = false; $wire.call('saveOne', true)"
                            wire:loading.attr="disabled"
                            wire:target="saveOne"
                            style="grid-column: 1 / -1;"
                            class="col-span-2 rounded-xl bg-primary-600 hover:bg-primary-700 disabled:opacity-60 py-2.5 text-sm font-semibold text-white transition ">
                            <span wire:loading.remove wire:target="saveOne">
                                <span class="block">Simpan & Lanjut</span>
                                @if($nextJudul)
                                    <span class="block text-[11px] font-normal text-primary-100 mt-0.5 leading-tight whitespace-normal">
                                        Berikutnya ({{ $nextStepNumber }}/{{ $totalSteps }}): {{ $nextJudul }}
                                    </span>
                                @endif
                            </span>
                            <span wire:loading wire:target="saveOne">Menyimpan...</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Submit validation confirmation modal --}}
    @if ($showSubmitConfirmModal)
        <div
            x-data="{ open: false }"
            x-init="$nextTick(() => open = true)"
            x-show="open"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-out duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-on:keydown.escape.window="open = false; setTimeout(() => $wire.set('showSubmitConfirmModal', false), 100)"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] bg-black/40 backdrop-blur-sm">
            <div
                x-show="open"
                role="dialog"
                aria-modal="true"
                aria-labelledby="confirm-submit-title"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-3"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-out duration-100"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 translate-y-2"
                class="relative bg-white rounded-2xl shadow-2xl w-full sm:max-w-sm flex flex-col max-h-[85dvh]">

                <div class="overflow-y-auto flex-1 p-6 space-y-2">
                    <p id="confirm-submit-title" class="text-sm font-semibold text-gray-900 leading-snug">
                        {{ $validStatus === 'rejected' ? 'Ajukan ulang validasi?' : 'Ajukan validasi bulan ini?' }}
                    </p>
                    <p class="text-xs text-gray-500 leading-relaxed">
                        @if($validStatus === 'rejected')
                            Pengajuan ulang akan mencatat data sebagai menunggu validasi dan sistem akan mencoba mengirim notifikasi WhatsApp ke penanggung jawab unit untuk meninjau kembali data {{ $monthLabel }}.
                        @else
                            Data akan diajukan ke penanggung jawab unit dan sistem akan mencoba mengirim notifikasi WhatsApp untuk meninjau capaian {{ $monthLabel }}.
                        @endif
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3 p-4 border-t border-gray-100">
                    <button type="button"
                        x-on:click="open = false; setTimeout(() => $wire.set('showSubmitConfirmModal', false), 100)"
                        class="rounded-xl border-2 border-gray-200 py-2.5 text-sm font-medium text-gray-600 hover:bg-gray-50 transition">
                        Batal
                    </button>
                    <button type="button"
                        x-on:click="open = false; $wire.call('submitValidation')"
                        wire:loading.attr="disabled"
                        wire:target="submitValidation"
                        class="rounded-xl bg-primary-600 hover:bg-primary-700 disabled:opacity-60 py-2.5 text-sm font-semibold text-white transition ">
                        <span wire:loading.remove wire:target="submitValidation">
                            {{ $validStatus === 'rejected' ? 'Ajukan Ulang Validasi' : 'Ajukan Validasi' }}
                        </span>
                        <span wire:loading wire:target="submitValidation">Mengirim...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Leave guard modal — teleported to body to avoid parent clip/transform --}}
    <template x-teleport="body">
        <div
            x-show="leaveModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] bg-black/40 backdrop-blur-sm"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-out duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0">
            <div
                x-show="leaveModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="leave-guard-title"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-4"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-out duration-100"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 translate-y-2"
                class="w-full sm:max-w-sm bg-white rounded-2xl shadow-xl p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="shrink-0 w-10 h-10 rounded-full bg-red-100 flex items-center justify-center">
                        @svg('heroicon-s-exclamation-triangle', 'w-5 h-5 text-red-500', ['aria-hidden' => 'true'])
                    </div>
                    <div>
                        <p id="leave-guard-title" class="font-semibold text-gray-900">Data belum disimpan</p>
                        <p class="text-sm text-gray-500 mt-1">Yakin ingin meninggalkan halaman? Data yang sudah diketik akan hilang.</p>
                    </div>
                </div>
                <div class="flex flex-col gap-2">
                    <button
                        x-on:click="leaveModal = false; setTimeout(() => $wire.saveAndLeave(leaveUrl, leaveMethod), 100)"
                        class="w-full py-3 rounded-xl bg-amber-500 hover:bg-amber-600 active:bg-amber-700 text-white text-sm font-semibold transition">
                        Simpan Data Dulu
                    </button>
                    <div class="flex items-center justify-between">
                        <button
                            x-on:click="leaveModal = false"
                            class="text-sm text-gray-500 hover:text-gray-700 underline underline-offset-2 transition">
                            Tetap di Sini
                        </button>
                        <button
                            x-on:click="leaveModal = false; setTimeout(() => leaveUrl ? Livewire.navigate(leaveUrl) : $wire[leaveMethod](), 100)"
                            class="text-sm text-red-500 hover:text-red-700 font-medium transition">
                            Tinggalkan tanpa simpan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

{{-- Unsaved input restore modal --}}
<template x-teleport="body">
    <div
        x-data="{ show: false, draftTime: '', onRestore: null, onDiscard: null }"
        x-on:show-draft-restore.window="show = true; draftTime = $event.detail.time; onRestore = $event.detail.onRestore; onDiscard = $event.detail.onDiscard"
        x-show="show"
        x-cloak
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] bg-black/40 backdrop-blur-sm"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-out duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0">
        <div
            x-show="show"
            role="dialog"
            aria-modal="true"
            aria-labelledby="draft-restore-title"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-4"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-out duration-100"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            class="w-full sm:max-w-sm bg-white rounded-2xl shadow-xl p-6 space-y-4">
            <div class="flex items-start gap-3">
                <div class="shrink-0 w-10 h-10 rounded-full bg-amber-100 flex items-center justify-center">
                    @svg('heroicon-s-document-text', 'w-5 h-5 text-amber-600', ['aria-hidden' => 'true'])
                </div>
                <div>
                    <p id="draft-restore-title" class="font-semibold text-gray-900">Perubahan belum disimpan</p>
                    <p class="text-sm text-gray-500 mt-1">Ada isian yang belum disimpan (<span x-text="draftTime"></span>). Pulihkan isian ini?</p>
                </div>
            </div>
            <div class="flex flex-col gap-2">
                <button
                    x-on:click="show = false; if (onRestore) onRestore()"
                    class="w-full py-3 rounded-xl bg-amber-500 hover:bg-amber-600 active:bg-amber-700 text-white text-sm font-semibold transition">
                    Pulihkan Isian
                </button>
                <button
                    x-on:click="show = false; if (onDiscard) onDiscard()"
                    class="w-full py-2.5 rounded-xl border-2 border-gray-200 text-sm font-semibold text-gray-700 hover:bg-gray-50 active:bg-gray-100 transition">
                    Buang Isian
                </button>
            </div>
        </div>
    </div>
</template>

{{-- Plain (non-@script) tag: Alpine evaluates x-data="inputHarianDraft()" synchronously
     during its initial DOM walk, before Livewire's @script blocks are guaranteed to have run. --}}
<script>
    function inputHarianDraft() {
        return {
            draftKey: null,
            restoreFlagKey: null,

            init() {
                const userId = {{ auth()->id() }};
                this.draftKey = `simutu_draft_inputharian_${userId}`;
                this.restoreFlagKey = `simutu_draft_restoring_${userId}`;

                if (sessionStorage.getItem(this.restoreFlagKey)) {
                    sessionStorage.removeItem(this.restoreFlagKey);
                    this.applyDraftInputs();
                } else {
                    this.maybeRestoreDraft();
                }

                setInterval(() => {
                    if (this.isComponentDirty()) this.saveDraft();
                }, 15000);

                window.addEventListener('beforeunload', () => {
                    if (this.isComponentDirty()) this.saveDraft();
                });

                window.addEventListener('livewire:dispatched', (e) => {
                    if (e.detail?.name === 'input-harian-saved') {
                        this.clearDraft();
                    }
                });
            },

            isComponentDirty() {
                if (!window.Livewire) return false;
                const component = Livewire.find(document.querySelector('[wire\\:id]')?.getAttribute('wire:id'));
                return !!component?.get('isDirty');
            },

            saveDraft() {
                const inputs = {};
                document.querySelectorAll('[data-draft-field]').forEach(el => {
                    inputs[el.dataset.draftField] = el.value;
                });

                if (Object.keys(inputs).length === 0) return;

                localStorage.setItem(this.draftKey, JSON.stringify({
                    savedAt: new Date().toISOString(),
                    url: window.location.href,
                    inputs,
                }));
            },

            maybeRestoreDraft() {
                const raw = localStorage.getItem(this.draftKey);
                if (!raw) return;

                let draft;
                try {
                    draft = JSON.parse(raw);
                } catch {
                    localStorage.removeItem(this.draftKey);
                    return;
                }

                const savedAt = new Date(draft.savedAt);
                const ageMinutes = (Date.now() - savedAt) / 60000;

                if (ageMinutes > 240) {
                    localStorage.removeItem(this.draftKey);
                    return;
                }

                const formattedTime = savedAt.toLocaleString('id-ID', {
                    day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit',
                });

                const self = this;
                window.dispatchEvent(new CustomEvent('show-draft-restore', {
                    detail: {
                        time: formattedTime,
                        onRestore() {
                            const hasFields = document.querySelectorAll('[data-draft-field]').length > 0;
                            if (!hasFields && draft.url) {
                                sessionStorage.setItem(self.restoreFlagKey, '1');
                                window.location.href = draft.url;
                                return;
                            }
                            self.applyDraftInputs();
                        },
                        onDiscard() {
                            self.clearDraft();
                        },
                    },
                }));
            },

            applyDraftInputs() {
                const raw = localStorage.getItem(this.draftKey);
                if (!raw) return;
                let draft;
                try { draft = JSON.parse(raw); } catch { return; }

                Object.entries(draft.inputs).forEach(([field, value]) => {
                    const el = document.querySelector(`[data-draft-field="${field}"]`);
                    if (el) {
                        el.value = value;
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });

                this.clearDraft();
            },

            clearDraft() {
                localStorage.removeItem(this.draftKey);
            },
        };
    }
</script>

<div x-data="inputHarianDraft()" x-init="init()" class="hidden"></div>

<script>
    document.addEventListener('livewire:navigate', (event) => {
        if (!window.Livewire) return;
        const component = Livewire.find(document.querySelector('[wire\:id]')?.getAttribute('wire:id'));
        if (!component) return;
        if (!component.get('selectedMappingId')) return;
        if (!component.get('isDirty') && !component.get('showConfirmModal')) return;
        event.preventDefault();
        const url = event.detail.url?.href ?? String(event.detail.url);
        window.dispatchEvent(new CustomEvent('show-leave-guard', { detail: { url } }));
    });
</script>
</x-filament-panels::page>
