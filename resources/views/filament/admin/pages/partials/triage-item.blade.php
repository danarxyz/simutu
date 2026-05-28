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

        @if(!empty($item['children']))
            <div class="mt-1.5 space-y-0.5">
                @foreach($item['children'] as $i => $child)
                    @php $isLast = $i === array_key_last($item['children']) && empty($item['children_more']); @endphp
                    <div class="flex items-baseline gap-1 text-xs text-gray-500">
                        <span class="flex-shrink-0 select-none text-gray-300">{{ $isLast ? '└' : '├' }}</span>
                        <span class="truncate">{{ $child['type_label'] }}@if($child['periode_label']) <span class="text-gray-400">·</span> {{ $child['periode_label'] }}@endif</span>
                    </div>
                @endforeach
                @if(!empty($item['children_more']))
                    <div class="pl-3 text-xs text-gray-400">+{{ $item['children_more'] }} lainnya</div>
                @endif
            </div>
        @elseif(!empty($item['subtitle']))
            <div class="mt-0.5 text-xs text-gray-500">{{ $item['subtitle'] }}</div>
        @endif
    </div>

    <div class="flex flex-shrink-0 items-center gap-2">
        <span class="text-xs font-medium {{ $labelColor }}">{{ $item['label'] }}</span>

        {{-- Primary action --}}
        @if(($item['action_type'] ?? '') === 'link')
            <a href="{{ $item['action_url'] }}"
               class="text-xs font-medium text-orange-600 hover:text-orange-700">
                {{ $item['action_label'] }}
            </a>
        @elseif(($item['action_type'] ?? '') === 'wa')
            <button class="flex items-center gap-1 rounded-md border border-green-200 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-100 transition-colors duration-100">
                <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" aria-hidden="true" />
                {{ $item['action_label'] }}
            </button>
        @endif

        {{-- Secondary: link ke record (PDSA/ATL) --}}
        @if($hasRecord)
            <a href="{{ $item['record_url'] }}"
               class="text-xs text-gray-400 hover:text-gray-600">
                Lihat →
            </a>
        @endif
    </div>
</div>
