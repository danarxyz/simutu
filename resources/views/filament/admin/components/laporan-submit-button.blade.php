@php
    $filtersReady = method_exists($this, 'reportFiltersReady') ? $this->reportFiltersReady() : true;
    $submitMethod = method_exists($this, 'load') ? 'load' : 'submit';
@endphp
<div class="flex h-full items-end pb-[2px]">
    <x-filament::button
        type="submit"
        color="primary"
        icon="heroicon-m-magnifying-glass"
        class="w-full"
        wire:loading.attr="disabled"
        wire:target="{{ $submitMethod }}"
        :disabled="! $filtersReady"
    >
        <span wire:loading.remove wire:target="{{ $submitMethod }}">
            @if(! $filtersReady)
                Tampilkan
            @elseif(! $this->filtersDirty)
                Perbarui
            @else
                Tampilkan
            @endif
        </span>
        <span wire:loading wire:target="{{ $submitMethod }}">Memuat...</span>
    </x-filament::button>
</div>
