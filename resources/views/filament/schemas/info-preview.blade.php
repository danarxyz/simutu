<div class="space-y-2 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
    @foreach ($rows as $row)
        <div class="flex gap-2">
            <span class="w-32 shrink-0 text-xs font-semibold text-gray-500 dark:text-gray-400">{{ $row['label'] }}</span>
            <span class="text-sm text-gray-800 dark:text-gray-200">{{ $row['value'] ?: '-' }}</span>
        </div>
    @endforeach
</div>
