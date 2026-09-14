<x-filament-panels::page>
    <div class="space-y-6">
    <x-filament::section collapsible>
        <x-slot name="heading">Filter</x-slot>
        <form wire:submit="load">
            <div wire:loading.class="pointer-events-none opacity-60 select-none" wire:target="load">
                {{ $this->form }}
            </div>
        </form>
    </x-filament::section>

    @if(! $selectedUnitId)
        <div class="rounded-xl border border-gray-200 bg-white px-6 py-10 text-center text-sm shadow-sm">
            @if($this->backgroundPreview)
                <img src="{{ $this->backgroundPreview }}" alt="Background Figura Mutu yang sedang aktif"
                     class="mx-auto mb-4 max-h-80 rounded-lg border border-gray-200">
                <p class="text-gray-500">Background aktif. Pilih unit dan tahun di atas, lalu klik Tampilkan untuk melihat figura lengkap.</p>
            @else
                <p class="text-gray-400">Pilih unit untuk melihat figura mutu.</p>
            @endif
        </div>
    @elseif(count($this->indicatorRows) === 0)
        <div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center text-gray-400 text-sm shadow-sm">
            Belum ada indikator aktif untuk unit ini di tahun {{ $this->selectedYear }}.
        </div>
    @else
        <div class="rounded-xl overflow-hidden border border-gray-200 shadow-sm">
            {{-- Viewer toolbar --}}
            <div class="bg-slate-700 px-4 py-2.5 flex items-center gap-3">
                <div class="hidden sm:flex items-center gap-1.5 flex-shrink-0">
                    <span class="w-3 h-3 rounded-full bg-slate-500"></span>
                    <span class="w-3 h-3 rounded-full bg-slate-500"></span>
                    <span class="w-3 h-3 rounded-full bg-slate-500"></span>
                </div>
                <x-heroicon-o-document-text class="w-4 h-4 text-slate-400 flex-shrink-0" />
                <span class="text-slate-200 text-sm font-medium truncate">
                    Figura Mutu — {{ $this->selectedUnit?->name }}
                </span>
                <span class="text-slate-500 text-xs flex-shrink-0">{{ $this->selectedYear }}</span>
            </div>

            {{-- PDF preview --}}
            <iframe
                src="{{ route('figura-mutu.pdf', ['unit' => $selectedUnitId, 'year' => $this->selectedYear, '_r' => $refreshKey]) }}#toolbar=0"
                class="w-full border-0"
                style="height: 80vh;">
            </iframe>
        </div>
    @endif
    </div>
</x-filament-panels::page>
