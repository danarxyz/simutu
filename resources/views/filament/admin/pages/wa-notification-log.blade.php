<x-filament-panels::page>
    @include('filament.admin.components.wa-quota-banner', [
        'show'      => $quotaWarning,
        'critical'  => $quotaCritical,
        'remaining' => $quotaRemaining,
        'cap'       => $quotaCap,
    ])

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3 mb-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Terkirim Hari Ini</p>
            <p class="mt-1 text-2xl font-bold text-gray-900">{{ $sentToday }}</p>
        </div>
        <div class="rounded-xl border border-red-100 bg-red-50 p-4 shadow-sm">
            <p class="text-xs font-medium text-red-500 uppercase tracking-wide">Gagal Hari Ini</p>
            <p class="mt-1 text-2xl font-bold text-red-700">{{ $failedToday }}</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Penggunaan Pesan Bulan Ini</p>
            <p class="mt-1 text-2xl font-bold {{ $quotaCritical ? 'text-red-700' : ($quotaWarning ? 'text-yellow-700' : 'text-gray-900') }}">
                {{ $quotaUsed }} <span class="text-sm font-normal text-gray-400">/ {{ $quotaCap }}</span>
            </p>
            <div class="mt-2 h-1.5 w-full rounded-full bg-gray-100">
                <div class="h-1.5 rounded-full transition-all {{ $quotaCritical ? 'bg-red-500' : ($quotaWarning ? 'bg-yellow-400' : 'bg-green-500') }}"
                     style="width: {{ min(100, round($quotaUsed / max(1, $quotaCap) * 100)) }}%"></div>
            </div>
        </div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
