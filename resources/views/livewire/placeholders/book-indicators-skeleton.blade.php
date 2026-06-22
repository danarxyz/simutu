<div class="animate-pulse space-y-0 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
    {{-- Header toolbar skeleton --}}
    <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-4 py-3">
        <div class="h-4 w-40 rounded bg-gray-200 dark:bg-gray-600"></div>
        <div class="h-8 w-36 rounded-lg bg-gray-200 dark:bg-gray-600"></div>
    </div>
    {{-- Table header --}}
    <div class="flex gap-4 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700 px-4 py-2.5">
        <div class="h-3 w-72 rounded bg-gray-200 dark:bg-gray-600"></div>
        <div class="h-3 w-20 rounded bg-gray-200 dark:bg-gray-600"></div>
        <div class="h-3 w-16 rounded bg-gray-200 dark:bg-gray-600"></div>
        <div class="h-3 w-16 rounded bg-gray-200 dark:bg-gray-600"></div>
    </div>
    {{-- Table rows --}}
    @foreach(range(1, 6) as $i)
        <div @class([
            'flex items-center gap-4 border-b border-gray-100 dark:border-gray-700 px-4 py-3',
            'bg-white dark:bg-gray-800' => $i % 2 !== 0,
            'bg-gray-50/50 dark:bg-gray-800/50' => $i % 2 === 0,
        ])>
            <div class="h-4 rounded bg-gray-200 dark:bg-gray-600" style="width: {{ 40 + ($i * 7 % 30) }}%"></div>
            <div class="h-5 w-20 rounded-full bg-gray-200 dark:bg-gray-600 ml-auto shrink-0"></div>
            <div class="h-4 w-12 rounded bg-gray-200 dark:bg-gray-600 shrink-0"></div>
            <div class="h-5 w-16 rounded-full bg-gray-200 dark:bg-gray-600 shrink-0"></div>
        </div>
    @endforeach
</div>
