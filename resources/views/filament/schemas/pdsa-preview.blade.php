<div class="space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
    @foreach ($steps as $step)
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $step['label'] }}</p>
            <p class="mt-1 whitespace-pre-wrap text-sm text-gray-800 dark:text-gray-200">{{ $step['content'] ?: '-' }}</p>
        </div>
        @if (!$loop->last)
            <hr class="border-gray-200 dark:border-gray-700" />
        @endif
    @endforeach
</div>
