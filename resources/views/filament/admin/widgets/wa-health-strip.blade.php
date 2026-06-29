@php
$cls = [
    'ok'      => 'bg-success-50 dark:bg-success-500/10 text-success-700 dark:text-success-400 ring-success-600/20',
    'warn'    => 'bg-warning-50 dark:bg-warning-500/10 text-warning-700 dark:text-warning-400 ring-warning-600/20',
    'danger'  => 'bg-danger-50 dark:bg-danger-500/10 text-danger-700 dark:text-danger-400 ring-danger-600/20',
    'neutral' => 'bg-gray-50 dark:bg-white/5 text-gray-600 dark:text-gray-400 ring-gray-400/15',
];
@endphp

<x-filament-widgets::widget>
    <div wire:poll.10s>
        @if ($overall !== 'ok')
            <div @class(['mb-3 flex items-center gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1', $cls[$overall]])>
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 shrink-0" />
                <span>
                    {{ $overall === 'danger'
                        ? 'WhatsApp perlu dicek sebelum pesan otomatis dikirim.'
                        : 'Ada hal yang perlu dipantau pada pengiriman WhatsApp.' }}
                </span>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ($tiles as $tile)
                <div @class(['rounded-xl p-3 ring-1', $cls[$tile['level']]])>
                    <div class="flex items-center gap-1.5 text-xs">
                        <x-filament::icon :icon="$tile['icon']" class="h-4 w-4 shrink-0" />
                        <span class="truncate">{{ $tile['label'] }}</span>
                    </div>
                    <div class="mt-1 text-lg font-semibold leading-tight">{{ $tile['value'] }}</div>
                    <div class="mt-0.5 text-xs opacity-75 truncate">{{ $tile['sub'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
