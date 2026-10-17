@props([
    'cell' => [],
    'inputUrl' => '#',
    'isToday' => false,
    'row' => [],
    'compact' => true,
])

@php
    $box = $compact ? 'h-10' : 'h-11 min-w-[44px]';
@endphp

@if($cell['future'])
    <div class="{{ $box }}"></div>

@elseif($cell['empty'])
    <a href="{{ $inputUrl }}"
       wire:navigate
       class="flex items-center justify-center {{ $box }} group/link active:scale-[0.97] transition-transform duration-150 [transition-timing-function:cubic-bezier(0.23,1,0.32,1)]">
        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[11px] font-medium
                     border border-dashed border-gray-300 dark:border-white/20
                     text-gray-400 dark:text-gray-500
                     group-hover/link:border-primary-400 group-hover/link:bg-primary-50 group-hover/link:text-primary-600
                     dark:group-hover/link:border-primary-500 dark:group-hover/link:bg-primary-500/10 dark:group-hover/link:text-primary-400
                     transition-colors duration-150">
            <x-heroicon-o-pencil-square class="w-3 h-3 shrink-0" />
            Isi
        </span>
    </a>

@elseif($cell['no_patient'])
    <div class="flex flex-col items-center justify-center {{ $box }}"
         x-tooltip="{
             content: @js('Tidak ada pasien/kegiatan · N: ' . $row['numerator_label'] . ' · D: ' . $row['denominator_label']),
             theme: $store.theme,
         }">
        <span class="text-sm font-medium text-gray-400 dark:text-gray-500 tabular-nums leading-none">0/0</span>
        <span class="text-[10px] text-gray-300 dark:text-gray-600 leading-none mt-0.5 uppercase tracking-wide">nihil</span>
    </div>

@else
    @php
        $isAbsolute = $row['is_absolute'] ?? false;
        $pct  = $cell['capaian_label'] ?? rtrim(rtrim(number_format($cell['capaian'], 2, '.', ''), '0'), '.') . '%';
        $nFmt = rtrim(rtrim(number_format($cell['n'], 2, '.', ''), '0'), '.');
        $dFmt = $cell['d'] === null ? '-' : rtrim(rtrim(number_format($cell['d'], 2, '.', ''), '0'), '.');
        $color = match($cell['status']) {
            'Tercapai'       => 'text-success-600 dark:text-success-400',
            'Tidak Tercapai' => 'text-danger-600 dark:text-danger-400',
            default          => 'text-gray-700 dark:text-gray-300',
        };
        $ariaLabel = $isAbsolute
            ? $row['numerator_label'] . ' = ' . $nFmt . '. Capaian: ' . $pct . '. Klik untuk edit'
            : 'N: ' . $row['numerator_label'] . ' = ' . $nFmt . '. D: ' . $row['denominator_label'] . ' = ' . $dFmt . '. Capaian: ' . $pct . '. Klik untuk edit';
        $tooltip = $isAbsolute
            ? $row['numerator_label'] . ' = ' . $nFmt . ' · Capaian: ' . $pct . ' · Klik untuk edit'
            : 'N: ' . $row['numerator_label'] . ' = ' . $nFmt . ' · D: ' . $row['denominator_label'] . ' = ' . $dFmt . ' · Capaian: ' . $pct . ' · Klik untuk edit';
    @endphp
    <a href="{{ $inputUrl }}"
       wire:navigate
       aria-label="{{ $ariaLabel }}"
       x-tooltip="{
           content: @js($tooltip),
           theme: $store.theme,
       }"
       class="flex flex-col items-center justify-center {{ $box }} group/link rounded hover:bg-primary-50 dark:hover:bg-primary-500/10 active:scale-[0.97] transition-[background-color,transform] duration-150 [transition-timing-function:cubic-bezier(0.23,1,0.32,1)]">
        <span class="text-sm font-semibold leading-none {{ $color }} group-hover/link:underline tabular-nums">{{ $pct }}</span>
        @unless ($isAbsolute)
            <span class="text-[10px] text-gray-400 dark:text-gray-500 leading-none mt-0.5 tabular-nums">{{ $nFmt }}/{{ $dFmt }}</span>
        @endunless
    </a>
@endif
