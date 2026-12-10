@php
    // Pindah antar jenis laporan. Sidebar hanya punya satu menu "Laporan mutu".
    $laporanTabs = \App\Filament\Admin\LaporanTabs::accessible();
@endphp
@if(count($laporanTabs) > 1)
    <nav aria-label="Jenis laporan" class="inline-flex flex-wrap gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/5">
        @foreach($laporanTabs as [$tabClass, $tabLabel])
            @php $tabActive = $this instanceof $tabClass; @endphp
            <a href="{{ $tabClass::getUrl() }}" wire:navigate @if($tabActive) aria-current="page" @endif
               class="inline-flex min-h-9 items-center rounded-lg px-4 text-sm transition {{ $tabActive ? 'bg-white font-semibold text-gray-950 dark:bg-gray-900 dark:text-white' : 'font-medium text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' }}">
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
@endif
