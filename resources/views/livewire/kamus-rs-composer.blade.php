<div class="flex h-full min-h-[600px]">

    {{-- PANEL NAVIGASI --}}
    <div class="w-64 shrink-0 border-r border-gray-200 dark:border-gray-700 overflow-y-auto p-4 space-y-1">

        {{-- Mode toggle --}}
        @if($this->canEdit())
        <div class="flex gap-2 mb-4">
            <button wire:click="$set('modeSunting', false)"
                class="flex-1 rounded px-2 py-1 text-sm {{ !$modeSunting ? 'bg-primary-500 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }}">
                Baca
            </button>
            <button wire:click="$set('modeSunting', true)"
                class="flex-1 rounded px-2 py-1 text-sm {{ $modeSunting ? 'bg-primary-500 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }}">
                Sunting
            </button>
        </div>
        @endif

        {{-- Bab Dapat Disunting --}}
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 mb-1">Dapat Disunting</p>
        @foreach(['sampul' => 'Sampul', 'pengantar' => 'Kata Pengantar', 'perdir' => 'Peraturan Direktur'] as $kunci => $label)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium dark:bg-primary-900/20 dark:text-primary-400' : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' }}">
            {{ $label }}
        </button>
        @endforeach

        {{-- Bab Terisi Otomatis --}}
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 mb-1 mt-4">Terisi Otomatis</p>
        @foreach(['pengesahan' => 'Lembar Pengesahan', 'daftar_isi' => 'Daftar Isi'] as $kunci => $label)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium dark:bg-primary-900/20 dark:text-primary-400' : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' }}">
            {{ $label }}
        </button>
        @endforeach

        <div class="border-t border-gray-200 dark:border-gray-700 my-2"></div>

        {{-- A. INM --}}
        <button wire:click="setBabAktif('inm')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === 'inm' ? 'bg-primary-50 text-primary-700 font-medium dark:bg-primary-900/20 dark:text-primary-400' : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' }}">
            A. INM
            <span class="text-xs text-gray-400">({{ $this->rsData['inm']->count() }})</span>
        </button>

        {{-- B. IMP-RS --}}
        <button wire:click="setBabAktif('imp_rs')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === 'imp_rs' ? 'bg-primary-50 text-primary-700 font-medium dark:bg-primary-900/20 dark:text-primary-400' : 'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' }}">
            B. IMP-RS
            <span class="text-xs text-gray-400">({{ $this->rsData['imp_rs']->count() }})</span>
        </button>

        {{-- C. IMP-Unit collapsible --}}
        <div>
            <button wire:click="toggleCabangImpUnit"
                class="w-full text-left px-3 py-1.5 rounded text-sm text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800 flex justify-between items-center">
                <span>C. IMP-Unit</span>
                <span class="text-xs">{{ $cabangImpUnit ? '▼' : '▶' }}</span>
            </button>
            @if($cabangImpUnit)
            <div class="ml-4 mt-1 space-y-0.5">
                @forelse($this->rsData['imp_unit'] as $unitNama => $indicators)
                    @if($unitNama !== 'Belum Dipetakan')
                    <button wire:click="setBabAktif('imp_unit', '{{ addslashes($unitNama) }}')"
                        class="w-full text-left px-3 py-1 rounded text-xs {{ $babAktif === 'imp_unit' && $unitAktif === $unitNama ? 'bg-primary-50 text-primary-700 font-medium dark:bg-primary-900/20 dark:text-primary-400' : 'text-gray-500 hover:bg-gray-50 dark:text-gray-400 dark:hover:bg-gray-800' }}">
                        {{ $unitNama }}
                        <span class="text-gray-400">({{ count($indicators) }})</span>
                    </button>
                    @endif
                @empty
                    <p class="px-3 py-1 text-xs text-gray-400">Belum ada unit dipetakan</p>
                @endforelse
            </div>
            @endif
        </div>

        {{-- Tombol Terbitkan --}}
        <div class="mt-6 pt-4 border-t border-gray-200 dark:border-gray-700">
            @if($this->canEdit())
            <button
                wire:click="terbitkan"
                wire:confirm="Terbitkan Kamus RS Tahun {{ $this->book->year }}? PDF akan dibuat dan tersedia di Riwayat Ekspor."
                class="w-full bg-primary-500 hover:bg-primary-600 text-white rounded px-3 py-2 text-sm font-medium">
                Terbitkan PDF
            </button>
            @endif
        </div>
    </div>

    {{-- AREA KONTEN --}}
    <div class="flex-1 overflow-y-auto p-6">
        @if($this->book->status->value === 'archived')
            <div class="mb-4 p-3 bg-yellow-50 border border-yellow-200 rounded text-sm text-yellow-800 dark:bg-yellow-900/20 dark:border-yellow-800 dark:text-yellow-300">
                Buku ini telah diarsipkan. Kamus hanya dapat dilihat, tidak dapat disunting atau diterbitkan.
            </div>
        @endif

        @if($babAktif === 'sampul')
            @include('livewire.kamus-rs.bab-manual', ['kunci' => 'sampul', 'judul' => 'Sampul'])
        @elseif($babAktif === 'pengantar')
            @include('livewire.kamus-rs.bab-manual', ['kunci' => 'pengantar', 'judul' => 'Kata Pengantar'])
        @elseif($babAktif === 'perdir')
            @include('livewire.kamus-rs.bab-manual', ['kunci' => 'perdir', 'judul' => 'Peraturan Direktur'])
        @elseif($babAktif === 'pengesahan')
            @include('livewire.kamus-rs.bab-pengesahan')
        @elseif($babAktif === 'daftar_isi')
            @include('livewire.kamus-rs.bab-daftar-isi')
        @elseif($babAktif === 'inm')
            @include('livewire.kamus-rs.bab-indikator', ['judul' => 'A. Indikator Mutu Nasional (INM)', 'indicators' => $this->rsData['inm']])
        @elseif($babAktif === 'imp_rs')
            @include('livewire.kamus-rs.bab-indikator', ['judul' => 'B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)', 'indicators' => $this->rsData['imp_rs']])
        @elseif($babAktif === 'imp_unit')
            @include('livewire.kamus-rs.bab-imp-unit', ['unitNama' => $unitAktif])
        @endif
    </div>
</div>
