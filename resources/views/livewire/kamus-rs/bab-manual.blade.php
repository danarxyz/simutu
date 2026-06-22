{{-- $kunci: 'sampul' | 'pengantar' | 'perdir'   $judul: string --}}
@php
    $section  = $this->manualSections[$kunci] ?? null;
    $formName = $kunci . 'Form';
@endphp

<div>
    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">{{ $judul }}</h2>

    @if($modeSunting && $this->canEdit())
        {{-- Mode Sunting --}}
        <form wire:submit.prevent="simpanBab('{{ $kunci }}')">
            {{ $this->{$formName} }}
            <div class="mt-4 flex gap-2">
                <button type="submit"
                    class="bg-primary-500 hover:bg-primary-600 text-white rounded px-4 py-2 text-sm font-medium">
                    Simpan
                </button>
                <button type="button" wire:click="$set('modeSunting', false)"
                    class="bg-gray-100 hover:bg-gray-200 text-gray-700 rounded px-4 py-2 text-sm dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600">
                    Pratinjau
                </button>
            </div>
        </form>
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
