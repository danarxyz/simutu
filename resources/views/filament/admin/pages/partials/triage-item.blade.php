@php
    $isUrgent   = ($item['type'] ?? '') === 'urgent';
    $dotColor   = $isUrgent ? 'bg-red-500' : 'bg-amber-500';
    $labelColor = $isUrgent ? 'text-red-600 dark:text-red-400' : 'text-amber-600 dark:text-amber-400';
    $rowClass   = $isUrgent ? 'triage-urgent' : 'triage-attention';
    $hasRecord  = ! empty($item['record_url']);
@endphp

<div class="{{ $rowClass }} flex items-start gap-3 px-4 py-3 bg-white dark:bg-gray-900">
    <div class="mt-2 h-1.5 w-1.5 flex-shrink-0 rounded-full {{ $dotColor }}"></div>

    <div class="min-w-0 flex-1">
        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $item['title'] }}</div>

        @if(!empty($item['children']))
            <div class="mt-1.5 space-y-0.5">
                @foreach($item['children'] as $i => $child)
                    @php $isLast = $i === array_key_last($item['children']) && empty($item['children_more']); @endphp
                    <div class="flex items-baseline gap-1 text-xs text-gray-500 dark:text-gray-400">
                        <span class="flex-shrink-0 select-none text-gray-300 dark:text-gray-600">{{ $isLast ? '└' : '├' }}</span>
                        <span class="truncate">{{ $child['type_label'] }}@if($child['periode_label']) <span class="text-gray-400 dark:text-gray-500">·</span> {{ $child['periode_label'] }}@endif</span>
                    </div>
                @endforeach
                @if(!empty($item['children_more']))
                    <div class="pl-3 text-xs text-gray-400 dark:text-gray-500">+{{ $item['children_more'] }} lainnya</div>
                @endif
            </div>
        @elseif(!empty($item['subtitle']))
            <div class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $item['subtitle'] }}</div>
        @endif
    </div>

    <div class="flex flex-shrink-0 items-center gap-2">
        <span class="text-xs font-medium {{ $labelColor }}">{{ $item['label'] }}</span>

        {{-- Primary action --}}
        @if(($item['action_type'] ?? '') === 'link')
            <a href="{{ $item['action_url'] }}"
               class="text-xs font-medium text-orange-600 hover:text-orange-700 dark:text-orange-400 dark:hover:text-orange-300">
                {{ $item['action_label'] }}
            </a>
        @elseif(($item['action_type'] ?? '') === 'wa')
            @if($item['action_url'] ?? null)
                <a href="{{ $item['action_url'] }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="flex items-center gap-1 rounded-md border border-green-200 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-100 transition-colors duration-100 dark:border-green-700 dark:bg-green-950 dark:text-green-300 dark:hover:bg-green-900">
                    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" aria-hidden="true" />
                    {{ $item['action_label'] }}
                </a>
            @else
                <span class="flex items-center gap-1 rounded-md border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-medium text-gray-400 cursor-not-allowed dark:border-gray-700 dark:bg-gray-800 dark:text-gray-500"
                      title="PIC unit belum punya nomor WA">
                    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" aria-hidden="true" />
                    {{ $item['action_label'] }}
                </span>
            @endif
        @endif

        {{-- Secondary: link ke record (PDSA/ATL) --}}
        @if($hasRecord)
            <a href="{{ $item['record_url'] }}"
               class="text-xs text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300">
                Lihat →
            </a>
        @endif
    </div>
</div>
