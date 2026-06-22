<div class="flex min-h-[600px] overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">

    {{-- SIDEBAR KIRI --}}
    <div class="flex w-52 shrink-0 flex-col border-r border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">

        {{-- Mode toggle + Terbitkan --}}
        @if($this->canEdit())
            <div class="space-y-2 border-b border-gray-100 p-3 dark:border-gray-800">
                <div class="flex overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                    <button type="button" wire:click="$set('modeSunting', false)"
                        class="flex flex-1 items-center justify-center gap-1 py-1.5 text-xs font-medium transition-colors
                            {{ !$modeSunting
                                ? 'bg-gray-800 text-white dark:bg-gray-600'
                                : 'bg-white text-gray-500 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-gray-700' }}">
                        <x-heroicon-o-eye class="h-3.5 w-3.5" />
                        Baca
                    </button>
                    <button type="button" wire:click="$set('modeSunting', true)"
                        class="flex flex-1 items-center justify-center gap-1 py-1.5 text-xs font-medium transition-colors
                            {{ $modeSunting
                                ? 'bg-primary-500 text-white'
                                : 'bg-white text-gray-500 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-gray-700' }}">
                        <x-heroicon-o-pencil-square class="h-3.5 w-3.5" />
                        Sunting
                    </button>
                </div>
                <button type="button" wire:click="terbitkan"
                    wire:confirm="Terbitkan Kamus RS Tahun {{ $this->book->year }}? PDF akan dibuat dan tersedia di Riwayat Ekspor."
                    class="w-full rounded-lg bg-primary-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-600">
                    Terbitkan PDF
                </button>
            </div>
        @endif

        {{-- Navigasi --}}
        <nav class="flex-1 overflow-y-auto p-2">

            {{-- Dapat Disunting --}}
            <div class="mb-4">
                <p class="mb-1 px-2 text-[10px] font-semibold uppercase tracking-wider
                    {{ $modeSunting ? 'text-primary-500 dark:text-primary-400' : 'text-gray-400 dark:text-gray-500' }}">
                    {{ $modeSunting ? 'Sedang Disunting' : 'Dapat Disunting' }}
                </p>
                @foreach(['sampul' => 'Sampul', 'pengantar' => 'Kata Pengantar', 'perdir' => 'Peraturan Direktur'] as $kunci => $label)
                    <button type="button" wire:click="setBabAktif('{{ $kunci }}')"
                        class="flex w-full items-center rounded-md px-2 py-1.5 text-left text-sm transition-colors
                            {{ $babAktif === $kunci
                                ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                                : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">
                        @if($babAktif === $kunci && $modeSunting)
                            <x-heroicon-o-pencil class="mr-1.5 h-3.5 w-3.5 shrink-0 text-primary-500" />
                        @else
                            <span class="mr-1.5 h-3.5 w-3.5 shrink-0"></span>
                        @endif
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            {{-- Terisi Otomatis --}}
            <div>
                <p class="mb-1 px-2 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                    Terisi Otomatis
                </p>
                @foreach(['pengesahan' => 'Lembar Pengesahan', 'daftar_isi' => 'Daftar Isi'] as $kunci => $label)
                    <button type="button" wire:click="setBabAktif('{{ $kunci }}')"
                        class="flex w-full items-center rounded-md px-2 py-1.5 text-left text-sm transition-colors
                            {{ $babAktif === $kunci
                                ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                                : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">
                        <span class="mr-1.5 h-3.5 w-3.5 shrink-0"></span>
                        {{ $label }}
                    </button>
                @endforeach

                <button type="button" wire:click="setBabAktif('inm')"
                    class="flex w-full items-center rounded-md px-2 py-1.5 text-left text-sm transition-colors
                        {{ $babAktif === 'inm'
                            ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                            : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">
                    <span class="mr-1.5 h-3.5 w-3.5 shrink-0"></span>
                    <span class="flex-1">A. INM</span>
                    <span class="ml-1 text-xs text-gray-400">({{ $this->rsData['inm']->count() }})</span>
                </button>

                <button type="button" wire:click="setBabAktif('imp_rs')"
                    class="flex w-full items-center rounded-md px-2 py-1.5 text-left text-sm transition-colors
                        {{ $babAktif === 'imp_rs'
                            ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                            : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">
                    <span class="mr-1.5 h-3.5 w-3.5 shrink-0"></span>
                    <span class="flex-1">B. IMP-RS</span>
                    <span class="ml-1 text-xs text-gray-400">({{ $this->rsData['imp_rs']->count() }})</span>
                </button>

                <button type="button" wire:click="toggleCabangImpUnit"
                    class="flex w-full items-center rounded-md px-2 py-1.5 text-left text-sm transition-colors
                        {{ $babAktif === 'imp_unit'
                            ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                            : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">
                    <x-heroicon-o-chevron-down class="mr-1.5 h-3.5 w-3.5 shrink-0 transition-transform {{ $cabangImpUnit ? '' : '-rotate-90' }}" />
                    <span class="flex-1">C. IMP-Unit</span>
                </button>

                @if($cabangImpUnit)
                    <div class="ml-4 mt-0.5 space-y-0.5 border-l border-gray-200 pl-2 dark:border-gray-700">
                        @forelse($this->rsData['imp_unit'] as $unitNama => $indicators)
                            @if($unitNama !== 'Belum Dipetakan')
                                <button type="button" wire:click="setBabAktif('imp_unit', '{{ addslashes($unitNama) }}')"
                                    class="flex w-full items-center rounded-md px-2 py-1 text-left text-xs transition-colors
                                        {{ $babAktif === 'imp_unit' && $unitAktif === $unitNama
                                            ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                                            : 'text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800' }}">
                                    <span class="flex-1 truncate">{{ $unitNama }}</span>
                                    <span class="ml-1 text-gray-400">({{ count($indicators) }})</span>
                                </button>
                            @endif
                        @empty
                            <p class="px-2 py-1 text-xs text-gray-400">Belum ada unit</p>
                        @endforelse
                    </div>
                @endif
            </div>
        </nav>
    </div>

    {{-- AREA KONTEN --}}
    <div class="min-w-0 flex-1 overflow-y-auto bg-white p-6 dark:bg-gray-900">

        @if($this->book->status->value === 'archived')
            <div class="mb-4 rounded-lg border border-yellow-200 bg-yellow-50 p-3 text-sm text-yellow-800 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-300">
                Buku ini telah diarsipkan. Kamus hanya dapat dilihat, tidak dapat disunting atau diterbitkan.
            </div>
        @endif

        {{-- Banner mode sunting (hanya untuk bagian yang bisa disunting) --}}
        @if($modeSunting && in_array($babAktif, ['sampul', 'pengantar', 'perdir']))
            <div class="mb-4 flex items-center gap-2 rounded-lg border border-primary-200 bg-primary-50 px-3 py-2 text-sm text-primary-700 dark:border-primary-800 dark:bg-primary-900/20 dark:text-primary-400">
                <x-heroicon-o-pencil-square class="h-4 w-4 shrink-0" />
                Mode Sunting aktif. Simpan perubahan setelah selesai mengedit.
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
