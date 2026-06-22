{{-- $kunci: 'sampul' | 'pengantar' | 'perdir'   $judul: string --}}
@php $section = $this->manualSections[$kunci] ?? null; @endphp

<div>
    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">{{ $judul }}</h2>

    @if($modeSunting && $this->canEdit())
        {{-- Mode Sunting: TinyEditor (diisi Task 4) --}}
        <div class="text-center py-8 text-gray-400 border-2 border-dashed border-gray-200 rounded">
            <p class="text-sm">Editor akan tersedia setelah TinyEditor diinstall (Task 4).</p>
        </div>
    @else
        {{-- Mode Baca --}}
        @if($section?->konten)
            @include('exports.partials.kamus-manual-content', ['html' => $section->konten])
        @else
            <div class="text-center py-12 text-gray-400">
                <x-heroicon-o-document-text class="w-10 h-10 mx-auto mb-3 opacity-40" />
                <p class="text-sm font-medium">Belum ada konten untuk bab ini.</p>
                @if($this->canEdit())
                    <p class="text-xs mt-1">Klik <strong>Sunting</strong> untuk mulai menyusun.</p>
                @endif
            </div>
        @endif
    @endif
</div>
