<div class="flex h-full items-end pb-[2px]">
    <x-filament::button
        type="submit"
        color="primary"
        icon="heroicon-m-magnifying-glass"
        class="w-full"
        wire:loading.attr="disabled"
        wire:target="submit"
        :disabled="! $this->filtersDirty"
    >
        <span wire:loading.remove wire:target="submit">
            @if(! $this->filtersDirty)
                Sudah Tampil
            @else
                Tampilkan
            @endif
        </span>
        <span wire:loading wire:target="submit">Memuat...</span>
    </x-filament::button>
</div>
