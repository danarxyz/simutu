{{-- Read-only variable chips untuk test send modal --}}
@if(count($vars))
<div class="flex flex-wrap gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 pb-3 pt-4 dark:border-white/10 dark:bg-white/5">
    <span class="w-full text-xs text-gray-400">Nilai yang akan dikirim ke penerima:</span>
    @foreach($vars as $v)
        <span
            x-tooltip="'{{ addslashes($v['example']) }}'"
            class="inline-flex select-none items-center gap-1.5 rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-500 dark:border-white/20 dark:bg-white/5 dark:text-gray-400">
            {{ $v['label'] }}
            <span class="max-w-[160px] truncate font-mono text-gray-400">{{ $v['example'] }}</span>
        </span>
    @endforeach
</div>
@endif
