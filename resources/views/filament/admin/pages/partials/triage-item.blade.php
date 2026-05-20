@php
    $isUrgent   = ($item['type'] ?? '') === 'urgent';
    $dotColor   = $isUrgent ? 'bg-red-500' : 'bg-amber-500';
    $labelColor = $isUrgent ? 'text-red-600' : 'text-amber-600';
    $rowClass   = $isUrgent ? 'triage-urgent' : 'triage-attention';
    $hasRecord  = ! empty($item['record_url']);
@endphp

<div class="{{ $rowClass }} flex items-start gap-3 px-4 py-3 bg-white">
    <div class="mt-2 h-1.5 w-1.5 flex-shrink-0 rounded-full {{ $dotColor }}"></div>

    <div class="min-w-0 flex-1">
        <div class="text-sm font-medium text-gray-900">{{ $item['title'] }}</div>
        <div class="mt-0.5 text-xs text-gray-500">{{ $item['subtitle'] }}</div>
    </div>

    <div class="flex flex-shrink-0 items-center gap-2">
        <span class="text-xs font-medium {{ $labelColor }}">{{ $item['label'] }}</span>

        {{-- Primary action --}}
        @if(($item['action_type'] ?? '') === 'link')
            <a href="{{ $item['action_url'] }}"
               wire:navigate
               class="text-xs font-medium text-orange-600 hover:text-orange-700">
                {{ $item['action_label'] }}
            </a>
        @elseif(($item['action_type'] ?? '') === 'wa')
            <button class="flex items-center gap-1 rounded-md border border-green-200 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-100 transition-colors duration-100">
                <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" />
                {{ $item['action_label'] }}
            </button>
        @endif

        {{-- Secondary: link ke record (PDSA/ATL) --}}
        @if($hasRecord)
            <a href="{{ $item['record_url'] }}"
               wire:navigate
               class="text-xs text-gray-400 hover:text-gray-600">
                Lihat →
            </a>
        @endif
    </div>
</div>
