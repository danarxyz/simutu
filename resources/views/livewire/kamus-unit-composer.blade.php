<div class="flex min-h-[600px] overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">

    {{-- SIDEBAR KIRI --}}
    <div class="flex w-52 shrink-0 flex-col border-r border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">

        {{-- Unit selector --}}
        <div class="border-b border-gray-100 p-3 dark:border-gray-800">
            <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">Unit Kerja</p>
            <select wire:change="selectUnit($event.target.value)"
                class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-800 focus:border-primary-400 focus:outline-none focus:ring-1 focus:ring-primary-400 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                <option value="">Pilih Unit</option>
                @foreach($this->availableUnits as $unit)
                    <option value="{{ $unit->id }}" {{ $selectedUnitId == $unit->id ? 'selected' : '' }}>
                        {{ $unit->name }}
                    </option>
                @endforeach
            </select>
        </div>

        @if($selectedUnitId)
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
                        wire:confirm="Terbitkan Kamus Unit '{{ $this->selectedUnit?->name }}' Tahun {{ $this->book->year }}? PDF akan dibuat di Riwayat Ekspor."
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
                    @foreach([
                        'inm'              => 'INM',
                        'imp_rs'           => 'IMP-RS',
                        'imp_unit'         => 'IMP-Unit',
                        'unit_indicators'  => 'Indikator Unit',
                    ] as $kunci => $label)
                        <button type="button" wire:click="setBabAktif('{{ $kunci }}')"
                            class="flex w-full items-center rounded-md px-2 py-1.5 text-left text-sm transition-colors
                                {{ $babAktif === $kunci
                                    ? 'bg-primary-50 font-medium text-primary-700 dark:bg-primary-900/20 dark:text-primary-400'
                                    : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">
                            <span class="mr-1.5 h-3.5 w-3.5 shrink-0"></span>
                            <span class="flex-1">{{ $label }}</span>
                            @if($this->unitData)
                                <span class="ml-1 text-xs text-gray-400">({{ $this->unitData[$kunci]->count() }})</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </nav>
        @else
            <div class="flex flex-1 flex-col items-center justify-center p-4 text-center text-gray-400">
                <x-heroicon-o-building-office class="mb-2 h-8 w-8 opacity-30" />
                <p class="text-xs">Pilih unit kerja di atas</p>
            </div>
        @endif
    </div>

    {{-- AREA KONTEN --}}
    <div class="min-w-0 flex-1 overflow-y-auto bg-white p-6 dark:bg-gray-900">

        @if(! $selectedUnitId)
            <div class="flex h-full flex-col items-center justify-center text-gray-400">
                <x-heroicon-o-building-office class="mb-3 h-12 w-12 opacity-30" />
                <p class="text-sm font-medium">Pilih unit kerja untuk menyusun kamus.</p>
            </div>
        @else
            @if($this->book->status->value === 'archived')
                <div class="mb-4 rounded-lg border border-yellow-200 bg-yellow-50 p-3 text-sm text-yellow-800 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-300">
                    Buku ini telah diarsipkan. Kamus hanya dapat dilihat, tidak dapat disunting atau diterbitkan.
                </div>
            @endif

            {{-- Banner mode sunting --}}
            @if($modeSunting && in_array($babAktif, ['sampul', 'pengantar', 'perdir']))
                <div class="mb-4 flex items-center gap-2 rounded-lg border border-primary-200 bg-primary-50 px-3 py-2 text-sm text-primary-700 dark:border-primary-800 dark:bg-primary-900/20 dark:text-primary-400">
                    <x-heroicon-o-pencil-square class="h-4 w-4 shrink-0" />
                    Mode Sunting aktif. Simpan perubahan setelah selesai mengedit.
                </div>
            @endif

            @if(in_array($babAktif, ['sampul', 'pengantar', 'perdir']))
                @include('livewire.kamus-unit.bab-manual', [
                    'kunci' => $babAktif,
                    'judul' => ['sampul' => 'Sampul', 'pengantar' => 'Kata Pengantar', 'perdir' => 'Peraturan Direktur'][$babAktif],
                ])
            @elseif($this->unitData)
                @if($babAktif === 'inm')
                    @include('livewire.kamus-rs.bab-indikator', ['judul' => 'Indikator Mutu Nasional (INM)', 'indicators' => $this->unitData['inm']])
                @elseif($babAktif === 'imp_rs')
                    @include('livewire.kamus-rs.bab-indikator', ['judul' => 'Indikator Mutu Prioritas RS (IMP-RS)', 'indicators' => $this->unitData['imp_rs']])
                @elseif($babAktif === 'imp_unit')
                    @include('livewire.kamus-rs.bab-indikator', ['judul' => 'Indikator Mutu Prioritas Unit (IMP-Unit)', 'indicators' => $this->unitData['imp_unit']])
                @elseif($babAktif === 'unit_indicators')
                    @include('livewire.kamus-rs.bab-indikator', ['judul' => 'Indikator Mutu Unit', 'indicators' => $this->unitData['unit_indicators']])
                @endif
            @endif
        @endif
    </div>
</div>
