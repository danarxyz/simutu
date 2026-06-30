<div>
    @if ($active)
        @php
            $colors = match($type) {
                'warning' => 'bg-amber-50 border-amber-400 text-amber-900',
                'danger'  => 'bg-red-50 border-red-400 text-red-900',
                default   => 'bg-blue-50 border-blue-400 text-blue-900',
            };
            $iconColor = match($type) {
                'warning' => 'text-amber-500',
                'danger'  => 'text-red-500',
                default   => 'text-blue-500',
            };
            $icon = match($type) {
                'warning' => 'heroicon-m-exclamation-triangle',
                'danger'  => 'heroicon-m-x-circle',
                default   => 'heroicon-m-information-circle',
            };
        @endphp
        <div class="border-b {{ $colors }} px-4 py-3 flex items-center gap-3">
            <x-dynamic-component :component="$icon" class="w-5 h-5 shrink-0 {{ $iconColor }}" />
            <p class="flex-1 text-sm font-medium">{{ $message }}</p>
            <button wire:click="dismiss" class="shrink-0 opacity-60 hover:opacity-100 transition-opacity" aria-label="Tutup banner">
                <x-heroicon-m-x-mark class="w-4 h-4" />
            </button>
        </div>
    @endif
</div>
