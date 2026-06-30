<div class="space-y-1">
    @if($period)
        <div class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">
            Timeline: {{ $period->unit?->name }}
            &ndash;
            {{ \Carbon\Carbon::create(2000, $period->period_month, 1)->locale('id')->translatedFormat('F') }}
            {{ $period->period_year }}
        </div>
    @endif

    @forelse($timeline as $item)
        <div class="flex gap-3 py-2 border-b border-gray-100 dark:border-gray-700 last:border-0">
            <div class="w-32 shrink-0 text-xs text-gray-500 dark:text-gray-400 pt-0.5">
                {{ \Carbon\Carbon::parse($item['occurred_at'])->format('d/m/Y H:i') }}
            </div>
            <div class="flex-1">
                <div class="text-sm font-medium text-gray-800 dark:text-gray-200">
                    {{ $item['label'] }}
                </div>
                <div class="text-xs text-gray-500 dark:text-gray-400">
                    oleh {{ $item['actor'] }}
                    @if($item['reason'])
                        &ndash; {{ $item['reason'] }}
                    @endif
                </div>
                @if($item['type'] === 'export' && isset($item['properties']['data_hash']) && $item['properties']['data_hash'])
                    <div class="text-xs font-mono text-gray-400 mt-0.5">
                        hash: {{ substr($item['properties']['data_hash'], 0, 16) }}...
                    </div>
                @endif
            </div>
        </div>
    @empty
        <div class="text-sm text-gray-400 py-4 text-center">
            Belum ada aktivitas tercatat untuk periode ini.
        </div>
    @endforelse
</div>
