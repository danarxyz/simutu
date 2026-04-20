<div class="space-y-4">
    {{-- Filter bar --}}
    <div class="flex flex-wrap items-center gap-3 p-4 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-800">
        <span class="text-sm font-semibold text-gray-700 dark:text-gray-200">Filter Kategori:</span>

        @foreach([
            'nasional'       => 'Nasional (INM)',
            'prioritas_rs'   => 'Prioritas RS (IMP-RS)',
            'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
            'unit'           => 'Unit (IM-Unit)',
        ] as $value => $layerLabel)
            <button
                type="button"
                wire:click="$set('selectedLayer', '{{ $value }}')"
                @class([
                    'px-3 py-1.5 text-xs font-semibold rounded-lg border-2 transition-all cursor-pointer',
                    'bg-red-600 text-white border-red-600'     => $selectedLayer === $value && $value === 'nasional',
                    'bg-red-50 text-red-700 border-red-300 hover:bg-red-100'     => $selectedLayer !== $value && $value === 'nasional',
                    'bg-amber-600 text-white border-amber-600'  => $selectedLayer === $value && $value === 'prioritas_rs',
                    'bg-amber-50 text-amber-700 border-amber-300 hover:bg-amber-100' => $selectedLayer !== $value && $value === 'prioritas_rs',
                    'bg-blue-600 text-white border-blue-600'    => $selectedLayer === $value && $value === 'prioritas_unit',
                    'bg-blue-50 text-blue-700 border-blue-300 hover:bg-blue-100'  => $selectedLayer !== $value && $value === 'prioritas_unit',
                    'bg-gray-600 text-white border-gray-600'    => $selectedLayer === $value && $value === 'unit',
                    'bg-gray-50 text-gray-700 border-gray-300 hover:bg-gray-100'  => $selectedLayer !== $value && $value === 'unit',
                ])
            >
                {{ $layerLabel }}
            </button>
        @endforeach

        @if($selectedLayer)
            <button
                type="button"
                wire:click="$set('selectedLayer', null)"
                class="ml-auto text-xs text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-100 underline cursor-pointer"
            >
                Reset filter
            </button>
        @endif
    </div>

    {{-- State: belum pilih layer --}}
    @if(! $selectedLayer)
        <div class="flex flex-col items-center justify-center py-16 text-gray-400">
            <x-heroicon-o-table-cells class="w-12 h-12 mb-3" />
            <p class="text-sm font-medium">Pilih kategori di atas untuk menampilkan matrix pemetaan.</p>
        </div>

    {{-- State: tidak ada indikator --}}
    @elseif($this->bookIndicators->isEmpty())
        <div class="flex flex-col items-center justify-center py-16 text-gray-400">
            <x-heroicon-o-document-magnifying-glass class="w-12 h-12 mb-3" />
            <p class="text-sm font-medium">Tidak ada indikator kategori ini dalam buku.</p>
            <p class="text-xs mt-1">Tambahkan di tab Indikator terlebih dahulu.</p>
        </div>

    {{-- Matrix --}}
    @else
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-600">
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="bg-gray-100 dark:bg-gray-700">
                        <th class="sticky left-0 z-10 bg-gray-100 dark:bg-gray-700 px-4 py-3 text-left text-xs font-bold text-gray-700 dark:text-gray-200 border-b border-r border-gray-200 dark:border-gray-600 min-w-64">
                            Indikator
                        </th>
                        @foreach($this->units as $unit)
                            <th class="px-2 py-3 text-center text-xs font-bold text-gray-700 dark:text-gray-200 border-b border-r border-gray-200 dark:border-gray-600 min-w-28">
                                <div class="flex flex-col items-center gap-0.5">
                                    <span class="font-bold">{{ $unit->code }}</span>
                                    <span class="font-normal text-gray-500 dark:text-gray-400 leading-tight max-w-24 truncate" title="{{ $unit->name }}">{{ $unit->name }}</span>
                                </div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($this->bookIndicators as $bookIndicator)
                        <tr class="border-b border-gray-200 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="sticky left-0 z-10 bg-white dark:bg-gray-800 px-4 py-2.5 border-r border-gray-200 dark:border-gray-600">
                                <span class="text-sm font-medium text-gray-800 dark:text-gray-100 leading-snug">
                                    {{ $bookIndicator->indicator->judul_indikator }}
                                </span>
                            </td>
                            @foreach($this->units as $unit)
                                <td
                                    class="px-2 py-2 text-center border-r border-gray-100 dark:border-gray-700 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-600 transition-colors"
                                    wire:click="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})"
                                    wire:loading.class="opacity-50 pointer-events-none"
                                    wire:target="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})"
                                    title="{{ $this->isMapped($bookIndicator->id, $unit->id) ? 'Dipetakan — klik untuk hapus' : 'Belum dipetakan — klik untuk tambah' }}"
                                >
                                    <div wire:loading wire:target="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})" class="flex justify-center">
                                        <svg class="animate-spin h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                    </div>
                                    <div wire:loading.remove wire:target="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})">
                                        @if($this->isMapped($bookIndicator->id, $unit->id))
                                            <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-green-500 text-white">
                                                <x-heroicon-s-check class="w-4 h-4" />
                                            </span>
                                        @else
                                            <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gray-200 dark:bg-gray-600 text-gray-400 dark:text-gray-300">
                                                <x-heroicon-s-minus class="w-3 h-3" />
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="text-xs text-gray-400 dark:text-gray-500 text-right">
            {{ $this->bookIndicators->count() }} indikator × {{ $this->units->count() }} unit
        </p>
    @endif
</div>
