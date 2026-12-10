@php
    // Dock navigasi bawah, hanya di layar kecil (md:hidden). Sidebar desktop tidak berubah.
    // Setiap tujuan diperiksa canAccess(), jadi tombol yang tidak boleh dibuka tidak tampil.
    $dockUser = auth()->user();
    $dockItems = [];

    // Hook render Filament bisa ikut jalan di panel lain; dock hanya milik panel unit.
    if ($dockUser && filament()->getCurrentPanel()?->getId() === 'unit') {
        $dockPages = [
            ['class' => \App\Filament\Unit\Pages\Dashboard::class,    'label' => 'Beranda', 'icon' => 'heroicon-o-home'],
            ['class' => \App\Filament\Unit\Pages\RiwayatHarian::class, 'label' => 'Riwayat', 'icon' => 'heroicon-o-calendar-days'],
            ['class' => \App\Filament\Unit\Pages\InputHarian::class,   'label' => 'Input harian', 'icon' => 'heroicon-o-plus', 'primary' => true],
            ['class' => \App\Filament\Unit\Pages\LaporanUnit::class,   'label' => 'Laporan', 'icon' => 'heroicon-o-chart-bar'],
        ];

        foreach ($dockPages as $page) {
            if (! $page['class']::canAccess()) {
                continue;
            }
            $url = $page['class']::getUrl(panel: 'unit');
            $dockItems[] = $page + [
                'url' => $url,
                'active' => rtrim(request()->url(), '/') === rtrim($url, '/'),
            ];
        }

        $profileUrl = filament()->getProfileUrl();
        if ($profileUrl) {
            $dockItems[] = [
                'label' => 'Profil',
                'icon' => 'heroicon-o-user-circle',
                'url' => $profileUrl,
                'active' => rtrim(request()->url(), '/') === rtrim($profileUrl, '/'),
            ];
        }
    }
@endphp

@if(count($dockItems) >= 2)
    <style>@media (max-width: 767px) { .fi-main { padding-bottom: 6.5rem; } }</style>
    {{-- Disembunyikan selama menu samping terbuka: dock (z-30) menutupi bagian bawah menu. --}}
    <nav aria-label="Navigasi utama ponsel"
         x-data
         x-show="! $store.sidebar.isOpen"
         class="fixed inset-x-3 bottom-3 z-30 flex h-16 items-center justify-around rounded-[1.75rem] border border-gray-200 bg-white px-2 md:hidden"
         style="padding-bottom: env(safe-area-inset-bottom)">
        @foreach($dockItems as $item)
            @if($item['primary'] ?? false)
                <a href="{{ $item['url'] }}" wire:navigate aria-label="{{ $item['label'] }}" @if($item['active']) aria-current="page" @endif
                   class="flex h-13 w-13 items-center justify-center rounded-full bg-primary-600 text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500">
                    @svg($item['icon'], 'h-6 w-6', ['aria-hidden' => 'true'])
                </a>
            @else
                <a href="{{ $item['url'] }}" wire:navigate @if($item['active']) aria-current="page" @endif
                   class="flex min-h-11 min-w-14 flex-col items-center justify-center gap-0.5 text-[11px] font-semibold {{ $item['active'] ? 'text-primary-700' : 'text-gray-500' }} focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500">
                    @svg($item['icon'], 'h-6 w-6', ['aria-hidden' => 'true'])
                    {{ $item['label'] }}
                </a>
            @endif
        @endforeach
    </nav>
@endif
