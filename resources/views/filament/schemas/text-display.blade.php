<div class="space-y-1">
    @if($label ?? null)
        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</label>
    @endif
    <div class="text-sm text-gray-600 dark:text-gray-400">{{ $content ?? '-' }}</div>
</div>
