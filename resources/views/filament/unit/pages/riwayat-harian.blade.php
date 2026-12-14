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
                <div class="rounded-xl border bg-white dark:bg-gray-900 dark:border-white/10 border-gray-200 px-5 py-4 ">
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
                <div class="shrink-0">
                    <x-riwayat-harian.validation-stamp />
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
                            shadow-danger-200 dark:shadow-danger-900/30">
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
         class="rounded-xl border border-gray-200 bg-white dark:bg-gray-900 dark:border-white/10 p-8 text-center text-sm text-gray-400 animate-pulse ">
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

    {{-- ── Matrix table (desktop, md and up) ───────────────────────────── --}}
    <x-filament::section class="fi-section-table hidden md:block" wire:loading.remove wire:target="prevMonth,nextMonth,loadMatrix,selectedMonthNum,selectedYear,selectedUnitId">
        <div class="overflow-x-auto -mx-6 -my-6" data-drag-scroll>
            <table class="w-full text-sm divide-y divide-gray-200 dark:divide-white/10">

                {{-- Header --}}
                <thead class="{{ $periodValidationStatus === 'approved' ? 'bg-emerald-50/70 dark:bg-emerald-500/5' : ($periodValidationStatus === 'rejected' ? 'bg-danger-50/70 dark:bg-danger-500/5' : 'bg-gray-50 dark:bg-white/5') }} transition-colors duration-500">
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
                        <td data-sticky-column="number" class="sticky left-0 z-20 w-12 min-w-12 bg-white px-4 py-4 text-center text-xs text-gray-500 border-r border-gray-200 shadow-[1px_0_0_0_#e5e7eb] group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-gray-800 dark:border-white/10 dark:shadow-[1px_0_0_0_rgba(255,255,255,0.1)]">
                            {{ $idx + 1 }}
                        </td>

                        {{-- Indikator name --}}
                        <td data-sticky-column="indicator" class="sticky left-12 z-20 w-[280px] min-w-[280px] bg-white px-4 py-4 border-r border-gray-200 shadow-[1px_0_0_0_#e5e7eb] group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-gray-800 dark:border-white/10 dark:shadow-[1px_0_0_0_rgba(255,255,255,0.1)]">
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
                                    @unless($row['is_absolute'])
                                        <span class="text-[11px] text-gray-400 dark:text-gray-500 leading-snug">
                                            <span class="font-medium text-gray-500 dark:text-gray-400">D:</span> {{ $row['denominator_label'] }}
                                        </span>
                                    @endunless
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
                                <x-riwayat-harian.day-cell :cell="$cell" :input-url="$inputUrl" :row="$row" :compact="true" />
                            </td>
                        @endfor

                        {{-- Akumulasi --}}
                        <td class="px-4 py-4 text-center align-middle border-r border-gray-200 dark:border-white/10 bg-primary-50/40 dark:bg-primary-500/5">
                            @if($row['akumulasi_capaian'] !== null)
                                @php
                                    $ac = match($row['akumulasi_status']) {
                                        'Tercapai'       => 'text-success-600 dark:text-success-400',
                                        'Tidak Tercapai' => 'text-danger-600 dark:text-danger-400',
                                        default          => 'text-gray-900 dark:text-white',
                                    };
                                @endphp
                                <div class="flex flex-col items-center gap-0.5">
                                    <span class="text-base font-bold {{ $ac }}">{{ $row['akumulasi_label'] }}</span>
                                    @unless($row['is_absolute'])
                                        <span class="text-[10px] text-gray-400 dark:text-gray-500 tabular-nums">
                                            {{ number_format($row['total_n']) }}/{{ number_format($row['total_d']) }}
                                        </span>
                                    @endunless
                                </div>
                            @else
                                <span class="text-gray-300 dark:text-gray-700">-</span>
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
                            @php $mid = $row['mapping_id']; @endphp
                            <x-riwayat-harian.pj-action :iv="$iv" :mid="$mid" :period-validation-status="$periodValidationStatus" />
                        </td>
                        @endif

                    </tr>
                    @endforeach
                </tbody>

            </table>
        </div>
    </x-filament::section>

    {{-- ── Card list (mobile, below md) ─────────────────────────────────── --}}
    <div class="md:hidden space-y-3" wire:loading.remove wire:target="prevMonth,nextMonth,loadMatrix,selectedMonthNum,selectedYear,selectedUnitId">
        @foreach($tableData as $idx => $row)
            @php
                $iv  = $indicatorValidations[$row['mapping_id']] ?? null;
                $mid = $row['mapping_id'];
                $cardTone = $iv && $iv['status'] === 'approved' ? 'bg-emerald-50/30 dark:bg-emerald-500/3 border-emerald-100 dark:border-emerald-500/10'
                    : ($iv && $iv['status'] === 'rejected' ? 'bg-red-50/30 dark:bg-red-500/3 border-red-100 dark:border-red-500/10'
                    : 'bg-white dark:bg-gray-900 border-gray-200 dark:border-white/10');
            @endphp
            <div class="rounded-xl border {{ $cardTone }} p-4">

                {{-- Header: indicator + target --}}
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 dark:text-white leading-snug">{{ $row['judul'] }}</p>
                        <div class="flex items-center gap-1.5 mt-1">
                            <span class="text-[11px] text-gray-400 dark:text-gray-500 font-mono tracking-tight">{{ $row['kode'] }}</span>
                            @if($row['target_type'] === 'minimize')
                                <span class="shrink-0 text-[9px] text-gray-400 px-1 py-0.5 rounded border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5 font-normal">↓ min</span>
                            @endif
                        </div>
                    </div>
                    <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400">
                        {{ $row['target_label'] }}
                    </span>
                </div>

                {{-- Akumulasi + status, the primary scannable numbers on mobile --}}
                <div class="flex items-center justify-between mt-3 pt-3 border-t border-gray-100 dark:border-white/5">
                    <div>
                        @if($row['akumulasi_capaian'] !== null)
                            @php
                                $ac = match($row['akumulasi_status']) {
                                    'Tercapai'       => 'text-success-600 dark:text-success-400',
                                    'Tidak Tercapai' => 'text-danger-600 dark:text-danger-400',
                                    default          => 'text-gray-900 dark:text-white',
                                };
                            @endphp
                            <p class="text-xl font-bold tabular-nums {{ $ac }}">{{ $row['akumulasi_label'] }}</p>
                            <p class="text-[11px] text-gray-400 dark:text-gray-500 tabular-nums">
                                {{ $row['is_absolute'] ? '' : number_format($row['total_n']).'/'.number_format($row['total_d']) }} akumulasi
                            </p>
                        @else
                            <p class="text-xl font-bold text-gray-300 dark:text-gray-700">-</p>
                        @endif
                    </div>
                    @if($row['akumulasi_status'] === 'Tercapai')
                        <x-filament::badge color="success">Tercapai</x-filament::badge>
                    @elseif($row['akumulasi_status'] === 'Tidak Tercapai')
                        <x-filament::badge color="danger">Tidak Tercapai</x-filament::badge>
                    @else
                        <span class="text-gray-400 dark:text-gray-600 text-xs italic">Belum ada data</span>
                    @endif
                </div>

                {{-- Day strip: horizontally scrollable, 44px touch targets, snaps to today on load --}}
                <div class="mt-3 -mx-4 overflow-x-auto snap-x px-4 py-1" data-drag-scroll
                     x-data
                     x-init="$nextTick(() => $refs.todayChip?.scrollIntoView({ behavior: 'auto', inline: 'center', block: 'nearest' }))">
                    <div class="flex gap-1.5 pb-1">
                        @for($d = 1; $d <= $daysInMonth; $d++)
                            @php
                                $cell    = $row['days'][$d];
                                $dateStr = \Carbon\Carbon::create($selectedYear, $selectedMonthNum, $d)->format('Y-m-d');
                                $inputUrl = \Filament\Facades\Filament::getPanel('unit')->getUrl() . '/input-harian?tanggal=' . $dateStr;
                            @endphp
                            <div @if($d === $todayDay) x-ref="todayChip" @endif
                                 class="shrink-0 snap-center rounded-lg border border-gray-200 bg-white/80 px-1 py-1 dark:border-white/10 dark:bg-white/5 {{ $d === $todayDay ? 'border-primary-300 bg-primary-50/60 ring-1 ring-primary-400 dark:border-primary-500/50 dark:bg-primary-500/10 dark:ring-primary-500' : '' }}">
                                <p class="text-center text-[10px] font-medium text-gray-400 dark:text-gray-500 mb-0.5">{{ $d }}</p>
                                <x-riwayat-harian.day-cell :cell="$cell" :input-url="$inputUrl" :row="$row" :compact="false" />
                            </div>
                        @endfor
                    </div>
                </div>

                {{-- Aksi / Catatan Validasi (PJ only) --}}
                @if($isPj && in_array($periodValidationStatus, ['pending', 'approved', 'rejected']))
                    <div class="mt-3 pt-3 border-t border-gray-100 dark:border-white/5 flex items-center justify-between gap-2">
                        <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                            {{ $periodValidationStatus === 'pending' ? 'Aksi' : 'Catatan Validasi' }}
                        </span>
                        <x-riwayat-harian.pj-action :iv="$iv" :mid="$mid" :period-validation-status="$periodValidationStatus" />
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @endif


</div>
</x-filament-panels::page>
