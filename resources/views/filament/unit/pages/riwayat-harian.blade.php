<x-filament-panels::page>
<div class="space-y-4">

    {{-- ── Filter bar ──────────────────────────────────────────────────────── --}}
    <x-filament::section collapsible>
        <x-slot name="heading">Filter Laporan</x-slot>
        <x-slot name="headerEnd">
            @if($monthLabel)
                <div class="flex items-center gap-1 -my-1">
                    <button wire:click="prevMonth"
                            class="p-1 rounded-lg hover:bg-gray-100 dark:hover:bg-white/10 text-gray-400 dark:text-gray-500 transition">
                        <x-heroicon-o-chevron-left class="w-4 h-4" />
                    </button>
                    <span class="text-sm font-medium text-gray-600 dark:text-gray-300 w-32 text-center capitalize">
                        {{ $monthLabel }}
                    </span>
                    <button wire:click="nextMonth"
                            @if(\Carbon\Carbon::create($selectedYear, $selectedMonthNum, 1)->addMonth()->isFuture()) disabled @endif
                            class="p-1 rounded-lg hover:bg-gray-100 dark:hover:bg-white/10 text-gray-400 dark:text-gray-500 transition disabled:opacity-30 disabled:cursor-default">
                        <x-heroicon-o-chevron-right class="w-4 h-4" />
                    </button>
                </div>
            @endif
        </x-slot>
        {{ $this->form }}
    </x-filament::section>

    {{-- ── Validation status banner (PJ only) ─────────────────────────────── --}}
    @if($isPj && $activePeriodId)
        @if($periodValidationStatus === 'pending')
            <div class="rounded-xl border border-amber-200 dark:border-amber-400/20 bg-amber-50 dark:bg-amber-500/5 px-4 py-3 flex items-center gap-3">
                <x-heroicon-s-clock class="w-5 h-5 text-amber-500 shrink-0" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-amber-900 dark:text-amber-300">Menunggu tinjauan Anda</p>
                    <p class="text-xs text-amber-600 dark:text-amber-400 mt-0.5">Tinjau setiap indikator pada kolom Aksi di bawah, lalu klik Finalisasi Validasi setelah semua indikator selesai direview.</p>
                </div>
            </div>

            {{-- ── Review Progress Card (Phase 3 & 4) ──────────────────────── --}}
            @if(!empty($reviewSummary))
                <div class="rounded-xl border bg-white dark:bg-gray-900 dark:border-white/10 border-gray-200 px-5 py-4 shadow-sm">
                    <div class="flex items-center justify-between flex-wrap gap-4">
                        <div>
                            @if($reviewSummary['all_reviewed'])
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                                    ✓ Review indikator selesai
                                </p>
                            @else
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                                    {{ $reviewSummary['total'] - $reviewSummary['pending'] }} / {{ $reviewSummary['total'] }} indikator direview
                                </p>
                            @endif

                            <div class="flex gap-4 mt-1 text-xs text-gray-500 dark:text-gray-400">
                                @if($reviewSummary['approved'] > 0)
                                    <span class="text-emerald-600 dark:text-emerald-400 font-medium">✓ {{ $reviewSummary['approved'] }} valid</span>
                                @endif
                                @if($reviewSummary['rejected'] > 0)
                                    <span class="text-danger-600 dark:text-danger-400 font-medium">✗ {{ $reviewSummary['rejected'] }} tidak valid</span>
                                @endif
                                @if($reviewSummary['pending'] > 0)
                                    <span>{{ $reviewSummary['pending'] }} belum direview</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex gap-2 flex-wrap">
                            @if(!$reviewSummary['all_reviewed'])
                                {{ $this->approveAllRemainingAction }}
                            @endif

                            @if($reviewSummary['all_reviewed'])
                                {{ $this->finalizePeriodAction }}
                            @endif
                        </div>
                    </div>
                </div>
            @endif

        @elseif($periodValidationStatus === 'approved')
            <div class="rounded-xl border border-emerald-200 dark:border-emerald-400/20 bg-emerald-50 dark:bg-emerald-500/5 px-4 py-4 flex items-center gap-4">
                <div class="w-10 h-10 rounded-full bg-emerald-100 dark:bg-emerald-500/15 flex items-center justify-center shrink-0">
                    <x-heroicon-s-check-circle class="w-6 h-6 text-emerald-600 dark:text-emerald-400" />
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-emerald-900 dark:text-emerald-300">
                        Pengisian {{ $monthLabel }} telah dinyatakan valid
                    </p>
                    <p class="text-xs text-emerald-600 dark:text-emerald-400 mt-0.5">
                        Diverifikasi oleh <span class="font-medium">{{ $periodValidatorName }}</span>
                        pada {{ $periodApprovedAt }}
                        @if(count($tableData) > 0)
                            &middot; {{ $approvedIndicatorCount }} dari {{ count($tableData) }} indikator
                        @endif
                    </p>
                </div>
                <div class="shrink-0 -rotate-6 select-none pointer-events-none
                            border-[3px] border-double border-emerald-600 dark:border-emerald-500
                            rounded-md px-3 py-1.5 opacity-80
                            bg-white/70 dark:bg-gray-900/70
                            shadow-sm shadow-emerald-200 dark:shadow-emerald-900/30">
                    <p class="text-[11px] font-black uppercase tracking-[0.18em] text-emerald-700 dark:text-emerald-400 leading-none">
                        ✓ VALID
                    </p>
                    <p class="text-[9px] text-emerald-500 dark:text-emerald-500 text-center mt-0.5 font-medium leading-none">
                        DIVERIFIKASI
                    </p>
                </div>
            </div>

        @elseif($periodValidationStatus === 'rejected')
            <div class="rounded-xl border border-danger-200 dark:border-danger-500/20 bg-danger-50 dark:bg-danger-500/8 px-4 py-4 flex items-center gap-4">
                <div class="w-10 h-10 rounded-full bg-danger-100 dark:bg-danger-500/15 flex items-center justify-center shrink-0">
                    <x-heroicon-s-x-circle class="w-6 h-6 text-danger-600 dark:text-danger-400" />
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-danger-900 dark:text-danger-300">
                        Pengisian {{ $monthLabel }} perlu diperbaiki
                    </p>
                    <p class="text-xs text-danger-600 dark:text-danger-400 mt-0.5">
                        Ditinjau oleh <span class="font-medium">{{ $periodValidatorName }}</span>
                        pada {{ $periodApprovedAt }}
                        &middot; Notifikasi WhatsApp telah dikirim ke pengisi
                    </p>
                </div>
                <div class="shrink-0 rotate-6 select-none pointer-events-none
                            border-[3px] border-double border-danger-600 dark:border-danger-500
                            rounded-md px-3 py-1.5 opacity-80
                            bg-white/70 dark:bg-gray-900/70
                            shadow-sm shadow-danger-200 dark:shadow-danger-900/30">
                    <p class="text-[11px] font-black uppercase tracking-[0.18em] text-danger-700 dark:text-danger-400 leading-none">
                        ✗ REVISI
                    </p>
                    <p class="text-[9px] text-danger-500 dark:text-danger-500 text-center mt-0.5 font-medium leading-none">
                        DIPERLUKAN
                    </p>
                </div>
            </div>
        @endif
    @endif

    {{-- ── Loading ───────────────────────────────────────────────────────── --}}
    <div wire:loading wire:target="prevMonth,nextMonth,loadMatrix"
         class="rounded-xl border border-gray-200 bg-white dark:bg-gray-900 dark:border-white/10 p-8 text-center text-sm text-gray-400 animate-pulse shadow-sm">
        Memuat data...
    </div>

    {{-- ── Empty state ──────────────────────────────────────────────────── --}}
    @if(count($tableData) === 0)
        <div wire:loading.remove wire:target="prevMonth,nextMonth,loadMatrix,selectedMonthNum,selectedYear,selectedUnitId"
             class="rounded-xl border border-dashed border-gray-300 dark:border-white/10 p-12 text-center">
            <x-heroicon-o-table-cells class="mx-auto mb-3 h-10 w-10 text-gray-300 dark:text-gray-600" />
            <p class="text-sm text-gray-400 dark:text-gray-500">Belum ada indikator aktif untuk periode ini.</p>
        </div>

    @else

    {{-- ── Matrix table ─────────────────────────────────────────────────── --}}
    <x-filament::section class="fi-section-table" wire:loading.remove wire:target="prevMonth,nextMonth,loadMatrix,selectedMonthNum,selectedYear,selectedUnitId">
        <div class="overflow-x-auto -mx-6 -my-6" data-drag-scroll>
            <table class="w-full text-sm divide-y divide-gray-200 dark:divide-white/10">

                {{-- Header --}}
                <thead class="{{ $periodValidationStatus === 'approved' ? 'bg-emerald-50/70 dark:bg-emerald-500/5' : ($periodValidationStatus === 'rejected' ? 'bg-danger-50/70 dark:bg-danger-500/5' : 'bg-gray-50 dark:bg-white/5') }} transition-colors duration-500">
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

                        @for($d = 1; $d <= $daysInMonth; $d++)
                            <th scope="col" class="px-1 py-3.5 text-center text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider min-w-[72px] border-r border-gray-200 dark:border-white/10
                                {{ $d === $todayDay ? 'bg-gray-100 dark:bg-white/10' : '' }}">
                                {{ $d }}
                                @if($d === $todayDay)
                                    <div class="mx-auto mt-0.5 h-0.5 w-4 rounded-full bg-primary-400 dark:bg-primary-500"></div>
                                @endif
                            </th>
                        @endfor

                        <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-primary-600 dark:text-primary-400 uppercase tracking-wider min-w-[100px] border-r border-gray-200 dark:border-white/10 bg-primary-50/40 dark:bg-primary-500/5">
                            Akumulasi
                        </th>
                        <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider min-w-[160px]
                            {{ $isPj && in_array($periodValidationStatus, ['pending', 'approved', 'rejected']) ? 'border-r border-gray-200 dark:border-white/10' : '' }}">
                            Status
                        </th>
                        @if($isPj && in_array($periodValidationStatus, ['pending', 'approved', 'rejected']))
                        <th scope="col" class="px-4 py-3.5 text-center text-xs font-semibold uppercase tracking-wider min-w-[160px]
                            {{ $periodValidationStatus === 'approved' ? 'text-emerald-600 dark:text-emerald-400' : ($periodValidationStatus === 'rejected' ? 'text-danger-600 dark:text-danger-400' : 'text-gray-500 dark:text-gray-400') }}">
                            {{ $periodValidationStatus === 'pending' ? 'Aksi' : 'Catatan Validasi' }}
                        </th>
                        @endif
                    </tr>
                </thead>

                {{-- Body --}}
                {{-- ███ VALIDATION ENHANCEMENTS — flash animation on tbody. Remove x-data/x-on/:class to revert. ███ --}}
                <tbody
                    x-data="{ flash: false }"
                    x-on:period-just-approved.window="flash = true; setTimeout(() => { flash = false }, 1200)"
                    :class="flash ? 'validation-flash' : ''"
                    class="divide-y divide-gray-200 dark:divide-white/10 bg-white dark:bg-gray-900">
                {{-- ███ END VALIDATION ENHANCEMENTS — tbody ███ --}}
                    @foreach($tableData as $idx => $row)
                    @php
                        $iv = $indicatorValidations[$row['mapping_id']] ?? null;
                    @endphp
                    <tr class="fi-ta-row group hover:bg-gray-50 dark:hover:bg-white/5 transition duration-75
                        {{ $iv && $iv['status'] === 'approved' ? 'bg-emerald-50/30 dark:bg-emerald-500/3' : '' }}
                        {{ $iv && $iv['status'] === 'rejected' ? 'bg-red-50/30 dark:bg-red-500/3' : '' }}">

                        {{-- No --}}
                        <td class="px-4 py-4 text-center text-xs text-gray-500 border-r border-gray-200 dark:border-white/10">
                            {{ $idx + 1 }}
                        </td>

                        {{-- Indikator name --}}
                        <td class="px-4 py-4 border-r border-gray-200 dark:border-white/10">
                            <div class="flex flex-col gap-1">
                                <span class="text-sm font-medium text-gray-900 dark:text-white leading-snug">{{ $row['judul'] }}</span>
                                <div class="flex items-center gap-1.5">
                                    <span class="text-[11px] text-gray-400 dark:text-gray-500 font-mono tracking-tight">{{ $row['kode'] }}</span>
                                    @if($row['target_type'] === 'minimize')
                                        <span class="shrink-0 text-[9px] text-gray-400 px-1 py-0.5 rounded border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5 font-normal"
                                              title="Target: nilai serendah mungkin">↓ min</span>
                                    @endif
                                </div>
                                <div class="flex flex-col gap-0.5 mt-0.5">
                                    <span class="text-[11px] text-gray-400 dark:text-gray-500 leading-snug">
                                        <span class="font-medium text-gray-500 dark:text-gray-400">N:</span> {{ $row['numerator_label'] }}
                                    </span>
                                    <span class="text-[11px] text-gray-400 dark:text-gray-500 leading-snug">
                                        <span class="font-medium text-gray-500 dark:text-gray-400">D:</span> {{ $row['denominator_label'] }}
                                    </span>
                                </div>
                            </div>
                        </td>

                        {{-- Target --}}
                        <td class="px-4 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400">
                                {{ $row['target_label'] }}
                            </span>
                        </td>

                        {{-- Day cells --}}
                        @for($d = 1; $d <= $daysInMonth; $d++)
                            @php
                                $cell    = $row['days'][$d];
                                $dateStr = \Carbon\Carbon::create($selectedYear, $selectedMonthNum, $d)->format('Y-m-d');
                                $inputUrl = \Filament\Facades\Filament::getPanel('unit')->getUrl() . '/input-harian?tanggal=' . $dateStr;
                            @endphp
                            <td class="px-0.5 py-1.5 text-center border-r border-gray-200 dark:border-white/10 min-w-[72px]
                                {{ $d === $todayDay ? 'bg-primary-50/20 dark:bg-primary-500/5' : '' }}">

                                @if($cell['future'])
                                    <div class="h-10"></div>

                                @elseif($cell['empty'])
                                    <a href="{{ $inputUrl }}"
                                       wire:navigate
                                       class="flex items-center justify-center h-10 group/link">
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[11px] font-medium
                                                     border border-dashed border-gray-300 dark:border-white/20
                                                     text-gray-400 dark:text-gray-500
                                                     group-hover/link:border-primary-400 group-hover/link:bg-primary-50 group-hover/link:text-primary-600
                                                     dark:group-hover/link:border-primary-500 dark:group-hover/link:bg-primary-500/10 dark:group-hover/link:text-primary-400
                                                     transition">
                                            <x-heroicon-o-pencil-square class="w-3 h-3 shrink-0" />
                                            Isi
                                        </span>
                                    </a>

                                @elseif($cell['no_patient'])
                                    <div class="flex flex-col items-center justify-center h-10"
                                         title="Tidak ada pasien/kegiatan&#10;N: {{ $row['numerator_label'] }}&#10;D: {{ $row['denominator_label'] }}">
                                        <span class="text-sm font-medium text-gray-400 dark:text-gray-500 tabular-nums leading-none">0/0</span>
                                        <span class="text-[10px] text-gray-300 dark:text-gray-600 leading-none mt-0.5 uppercase tracking-wide">nihil</span>
                                    </div>

                                @else
                                    @php
                                        $pct  = rtrim(rtrim(number_format($cell['capaian'], 2, '.', ''), '0'), '.');
                                        $nFmt = rtrim(rtrim(number_format($cell['n'], 2, '.', ''), '0'), '.');
                                        $dFmt = rtrim(rtrim(number_format($cell['d'], 2, '.', ''), '0'), '.');
                                        $color = match($cell['status']) {
                                            'Tercapai'       => 'text-success-600 dark:text-success-400',
                                            'Tidak Tercapai' => 'text-danger-600 dark:text-danger-400',
                                            default          => 'text-gray-700 dark:text-gray-300',
                                        };
                                    @endphp
                                    <a href="{{ $inputUrl }}"
                                       wire:navigate
                                       class="flex flex-col items-center justify-center h-10 group/link rounded hover:bg-primary-50 dark:hover:bg-primary-500/10 transition"
                                       title="N: {{ $row['numerator_label'] }} = {{ $nFmt }}&#10;D: {{ $row['denominator_label'] }} = {{ $dFmt }}&#10;Capaian: {{ $pct }}%&#10;Klik untuk edit">
                                        <span class="text-sm font-semibold leading-none {{ $color }} group-hover/link:underline">{{ $pct }}%</span>
                                        <span class="text-[10px] text-gray-400 dark:text-gray-500 leading-none mt-0.5 tabular-nums">{{ $nFmt }}/{{ $dFmt }}</span>
                                    </a>
                                @endif

                            </td>
                        @endfor

                        {{-- Akumulasi --}}
                        <td class="px-4 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10 bg-primary-50/40 dark:bg-primary-500/5">
                            @if($row['akumulasi_capaian'] !== null)
                                @php
                                    $af = rtrim(rtrim(number_format($row['akumulasi_capaian'], 2, '.', ''), '0'), '.');
                                    $ac = match($row['akumulasi_status']) {
                                        'Tercapai'       => 'text-success-600 dark:text-success-400',
                                        'Tidak Tercapai' => 'text-danger-600 dark:text-danger-400',
                                        default          => 'text-gray-900 dark:text-white',
                                    };
                                @endphp
                                <div class="flex flex-col items-center gap-0.5">
                                    <span class="text-base font-bold {{ $ac }}">{{ $af }}%</span>
                                    <span class="text-[10px] text-gray-400 dark:text-gray-500 tabular-nums">
                                        {{ number_format($row['total_n']) }}/{{ number_format($row['total_d']) }}
                                    </span>
                                </div>
                            @else
                                <span class="text-gray-300 dark:text-gray-700">—</span>
                            @endif
                        </td>

                        {{-- Status --}}
                        <td class="px-4 py-4 text-center align-middle
                            {{ $isPj && in_array($periodValidationStatus, ['pending', 'approved']) ? 'border-r border-gray-200 dark:border-white/10' : '' }}">
                            @if($row['akumulasi_status'] === 'Tercapai')
                                <x-filament::badge color="success">Tercapai</x-filament::badge>
                            @elseif($row['akumulasi_status'] === 'Tidak Tercapai')
                                <x-filament::badge color="danger">Tidak Tercapai</x-filament::badge>
                            @else
                                <span class="text-gray-400 dark:text-gray-600 text-xs italic">Belum ada data</span>
                            @endif
                        </td>

                        {{-- Aksi / Catatan Validasi (PJ only) --}}
                        @if($isPj && in_array($periodValidationStatus, ['pending', 'approved', 'rejected']))
                        <td class="px-3 py-4 text-center align-middle">
                            @php
                                $mid = $row['mapping_id'];
                                $noteText = $iv ? trim(strip_tags($iv['note'] ?? '')) : '';
                            @endphp

                            @if(in_array($periodValidationStatus, ['approved', 'rejected']))
                                @if($iv && $iv['status'] === 'approved')
                                    <div class="flex flex-col items-center gap-0.5">
                                        <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                            <x-heroicon-s-check-circle class="w-3.5 h-3.5 shrink-0" />
                                            Valid
                                        </span>
                                        <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ $iv['validated_at'] }}</span>
                                        @if($noteText)
                                            <span class="text-[10px] text-gray-400 dark:text-gray-500 max-w-[140px] truncate italic"
                                                  title="{{ $noteText }}">
                                                {{ \Illuminate\Support\Str::limit($noteText, 35) }}
                                            </span>
                                        @endif
                                    </div>
                                @elseif($iv && $iv['status'] === 'rejected')
                                    <div class="flex flex-col items-center gap-0.5">
                                        <span class="inline-flex items-center gap-1 text-xs font-semibold text-danger-600 dark:text-danger-400">
                                            <x-heroicon-s-x-circle class="w-3.5 h-3.5 shrink-0" />
                                            Tidak Valid
                                        </span>
                                        <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ $iv['validated_at'] }}</span>
                                        @if($noteText)
                                            <span class="text-[10px] text-danger-400/70 dark:text-danger-500/60 max-w-[140px] truncate italic"
                                                  title="{{ $noteText }}">
                                                {{ \Illuminate\Support\Str::limit($noteText, 35) }}
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-gray-300 dark:text-gray-700 text-xs">—</span>
                                @endif

                            @else
                                {{-- Normal pending: show action buttons --}}
                                @if($iv && $iv['status'] === 'approved')
                                    <button
                                        x-data="{ pending: false }"
                                        x-on:click="pending = true; $wire.mountAction('validateIndicator', { mapping_id: {{ $mid }} }).finally(() => pending = false)"
                                        :disabled="pending"
                                        :class="pending ? 'opacity-60 cursor-wait' : 'hover:bg-success-50 dark:hover:bg-success-500/10'"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-white/5 border border-success-300 dark:border-success-500/40 px-2.5 py-1.5 text-xs font-semibold text-success-700 dark:text-success-400 shadow-sm transition">
                                        <x-heroicon-s-check-circle x-show="!pending" class="w-3.5 h-3.5 shrink-0" />
                                        <svg x-show="pending" class="w-3.5 h-3.5 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4z"/></svg>
                                        <span x-text="pending ? 'Memuat...' : 'Valid'"></span>
                                    </button>
                                @elseif($iv && $iv['status'] === 'rejected')
                                    <button
                                        x-data="{ pending: false }"
                                        x-on:click="pending = true; $wire.mountAction('validateIndicator', { mapping_id: {{ $mid }} }).finally(() => pending = false)"
                                        :disabled="pending"
                                        :class="pending ? 'opacity-60 cursor-wait' : 'hover:bg-danger-50 dark:hover:bg-danger-500/10'"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-white/5 border border-danger-300 dark:border-danger-500/40 px-2.5 py-1.5 text-xs font-semibold text-danger-700 dark:text-danger-400 shadow-sm transition">
                                        <x-heroicon-s-x-circle x-show="!pending" class="w-3.5 h-3.5 shrink-0" />
                                        <svg x-show="pending" class="w-3.5 h-3.5 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4z"/></svg>
                                        <span x-text="pending ? 'Memuat...' : 'Tidak Valid'"></span>
                                    </button>
                                @elseif($periodValidationStatus === 'pending')
                                    <button
                                        x-data="{ pending: false }"
                                        x-on:click="pending = true; $wire.mountAction('validateIndicator', { mapping_id: {{ $mid }} }).finally(() => pending = false)"
                                        :disabled="pending"
                                        :class="pending ? 'opacity-60 cursor-wait' : 'hover:bg-gray-50 dark:hover:bg-white/10'"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-white/5 border border-gray-200 dark:border-white/10 px-2.5 py-1.5 text-xs font-semibold text-gray-600 dark:text-gray-400 transition shadow-sm">
                                        <x-heroicon-o-clipboard-document-check x-show="!pending" class="w-3.5 h-3.5 shrink-0" />
                                        <svg x-show="pending" class="w-3.5 h-3.5 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4z"/></svg>
                                        <span x-text="pending ? 'Memuat...' : 'Validasi'"></span>
                                    </button>
                                @else
                                    <span class="text-gray-300 dark:text-gray-700 text-xs">—</span>
                                @endif
                            @endif

                        </td>
                        @endif

                    </tr>
                    @endforeach
                </tbody>

            </table>
        </div>
    </x-filament::section>

    @endif


</div>
</x-filament-panels::page>
