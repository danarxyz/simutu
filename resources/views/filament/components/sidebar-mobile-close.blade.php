<button
    type="button"
    x-data="{}"
    x-cloak
    x-show="$store.sidebar.isOpen"
    x-on:click="$store.sidebar.close()"
    class="simutu-sidebar-mobile-close"
    aria-label="Tutup menu"
>
    <x-filament::icon icon="heroicon-o-x-mark" class="h-6 w-6" />
</button>
