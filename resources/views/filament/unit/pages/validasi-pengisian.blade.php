<x-filament-panels::page>
<div class="space-y-6">

    {{-- Pending --}}
    <div class="space-y-3">
        <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wider">Menunggu Tinjauan</h2>

        @if(count($pendingPeriods) === 0)
            <div class="rounded-xl border border-dashed border-gray-300 dark:border-white/10 p-8 text-center">
                @svg('heroicon-o-clipboard-document-check', 'w-10 h-10 text-gray-300 dark:text-gray-600 mx-auto mb-3', ['aria-hidden' => 'true'])
                <p class="text-sm text-gray-400 dark:text-gray-500">Tidak ada pengisian yang menunggu validasi.</p>
            </div>
        @else
            <div class="space-y-2">
                @foreach($pendingPeriods as $p)
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-amber-200 dark:border-amber-400/20 bg-amber-50 dark:bg-amber-500/5 px-4 py-4 shadow-sm">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-amber-900 dark:text-amber-300 capitalize">
                                {{ $p['unit_name'] }} — {{ $p['month_year'] }}
                            </p>
                            <p class="text-xs text-amber-600 dark:text-amber-400 mt-0.5">
                                Diajukan: {{ $p['submitted_at'] }}
                            </p>
                            @if($p['total_validated'] > 0)
                                <p class="text-xs text-amber-800 dark:text-amber-400 mt-0.5">
                                    {{ $p['total_approved'] }} dari {{ $p['total_validated'] }} indikator sudah ditinjau
                                </p>
                            @endif
                            <p class="text-xs text-gray-400 dark:text-gray-500 mt-1 italic">
                                Biasanya divalidasi dalam 1–2 hari kerja
                            </p>
                        </div>
                        <a href="{{ $p['review_url'] }}"
                           wire:navigate
                           class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 px-3 py-2 text-xs font-semibold text-white transition shadow-sm">
                            @svg('heroicon-s-magnifying-glass', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                            Tinjau Data
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Rejected — menunggu pengisi ajukan ulang --}}
    @if(count($rejectedPeriods) > 0)
    <div class="space-y-3">
        <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wider">Tidak Valid — Menunggu Perbaikan</h2>
        <div class="space-y-2">
            @foreach($rejectedPeriods as $p)
                <div class="flex items-center justify-between gap-3 rounded-xl border border-red-200 dark:border-red-400/20 bg-red-50 dark:bg-red-500/5 px-4 py-3.5 shadow-sm">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-red-800 dark:text-red-300 capitalize">
                            {{ $p['unit_name'] }} — {{ $p['month_year'] }}
                        </p>
                        <p class="text-xs text-red-500 dark:text-red-400 mt-0.5">
                            Dinyatakan tidak valid: {{ $p['validated_at'] }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <x-filament::badge color="danger">Tidak Valid</x-filament::badge>
                        <a href="{{ $p['review_url'] }}"
                           wire:navigate
                           class="inline-flex items-center gap-1 rounded-lg border border-red-200 dark:border-red-400/20 bg-white dark:bg-white/5 hover:bg-red-50 dark:hover:bg-red-500/10 px-2.5 py-1.5 text-xs font-medium text-red-600 dark:text-red-400 transition">
                            @svg('heroicon-s-eye', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                            Lihat
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Approved --}}
    @if(count($approvedPeriods) > 0)
    <div class="space-y-3">
        <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wider">Sudah Valid</h2>
        <div class="space-y-2">
            @foreach($approvedPeriods as $p)
                <div class="flex items-center justify-between gap-3 rounded-xl border border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900 px-4 py-3.5 shadow-sm">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-700 dark:text-gray-200 capitalize">
                            {{ $p['unit_name'] }} — {{ $p['month_year'] }}
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">
                            Valid sejak: {{ $p['validated_at'] }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <x-filament::badge color="success">Valid</x-filament::badge>
                        <a href="{{ $p['review_url'] }}"
                           wire:navigate
                           class="inline-flex items-center gap-1 rounded-lg border border-gray-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-gray-50 dark:hover:bg-white/10 px-2.5 py-1.5 text-xs font-medium text-gray-600 dark:text-gray-300 transition">
                            @svg('heroicon-s-eye', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                            Lihat
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

</div>
</x-filament-panels::page>
