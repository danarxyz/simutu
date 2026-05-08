<x-filament-panels::page>
    <div class="mb-3 max-w-sm">
        {{ $this->form }}
    </div>

    @if(! $selectedUnitId)
        <div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center text-gray-400 text-sm shadow-sm">
            Pilih unit untuk melihat figura mutu.
        </div>
    @elseif(count($this->indicatorRows) === 0)
        <div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center text-gray-400 text-sm shadow-sm">
            Belum ada indikator aktif untuk unit ini di tahun {{ now()->year }}.
        </div>
    @else
        <div class="rounded-xl overflow-hidden border border-gray-200 shadow-sm">
            {{-- Viewer toolbar --}}
            <div class="bg-slate-700 px-4 py-2.5 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="hidden sm:flex items-center gap-1.5 flex-shrink-0">
                        <span class="w-3 h-3 rounded-full bg-slate-500"></span>
                        <span class="w-3 h-3 rounded-full bg-slate-500"></span>
                        <span class="w-3 h-3 rounded-full bg-slate-500"></span>
                    </div>
                    <div class="flex items-center gap-2 min-w-0">
                        <x-heroicon-o-document-text class="w-4 h-4 text-slate-400 flex-shrink-0" />
                        <span class="text-slate-200 text-sm font-medium truncate">
                            Figura Mutu — {{ $this->selectedUnit?->name }}
                        </span>
                        <span class="text-slate-500 text-xs flex-shrink-0">{{ now()->year }}</span>
                    </div>
                </div>
                <a href="{{ route('figura-mutu.pdf', ['unit' => $selectedUnitId, 'download' => 1]) }}"
                   target="_blank"
                   class="inline-flex items-center gap-1.5 rounded-md bg-slate-600 hover:bg-slate-500 px-3 py-1.5 text-xs font-medium text-slate-200 transition flex-shrink-0">
                    <x-heroicon-o-arrow-down-tray class="w-3.5 h-3.5" />
                    Unduh PDF
                </a>
            </div>

            {{-- PDF preview --}}
            <iframe
                src="{{ route('figura-mutu.pdf', ['unit' => $selectedUnitId]) }}#toolbar=0"
                class="w-full border-0"
                style="height: 80vh;">
            </iframe>
        </div>
    @endif
</x-filament-panels::page>
