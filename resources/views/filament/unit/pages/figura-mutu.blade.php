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

    @if(! $selectedUnitId || count($this->indicatorRows) === 0)
        <div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center text-gray-400 text-sm shadow-sm">
            @if(! $selectedUnitId)
                Pilih unit terlebih dahulu.
            @else
                Belum ada indikator aktif untuk unit ini di tahun {{ $this->selectedYear }}.
            @endif
        </div>
    @else
        <div class="rounded-xl overflow-hidden border border-gray-200 shadow-sm" x-data="{ loading: true, failed: false }">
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
            <div x-show="loading" class="flex h-[80vh] items-center justify-center bg-white text-sm text-gray-500"><x-filament::loading-indicator class="mr-2 h-5 w-5" /> Memuat pratinjau Figura Mutu...</div>
            <div x-show="failed" x-cloak class="flex h-[80vh] items-center justify-center bg-white px-6 text-center text-sm text-danger-600">Pratinjau tidak dapat dimuat. Gunakan tombol Unduh PDF atau klik Perbarui.</div>
            <iframe
                src="{{ route('figura-mutu.pdf', ['unit' => $selectedUnitId, 'year' => $this->selectedYear, '_r' => $refreshKey]) }}#toolbar=0"
                class="w-full border-0"
                style="height: 80vh; background: white;" title="Pratinjau Figura Mutu" x-show="! loading && ! failed" x-on:load="loading = false" x-on:error="loading = false; failed = true">
            </iframe>
        </div>
    @endif
    </div>
</x-filament-panels::page>
