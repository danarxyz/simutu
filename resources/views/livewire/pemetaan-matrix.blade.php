<div class="space-y-4" wire:init="initialize" x-on:matrix-load-data.window="$wire.initialize()">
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
                    'bg-primary-600 text-white border-primary-600 dark:bg-primary-500 dark:border-primary-500' => $selectedLayer === $value,
                    'bg-gray-100 text-gray-700 border-gray-300 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-600' => $selectedLayer !== $value,
                ])
            >
                {{ $layerLabel }}
            </button>
        @endforeach

        @if($selectedLayer !== 'nasional')
            <button
                type="button"
                wire:click="$set('selectedLayer', 'nasional')"
                class="ml-auto text-xs text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-100 underline cursor-pointer"
            >
                Reset filter
            </button>
        @endif
    </div>

    {{-- Skeleton loading --}}
    @if(! $dataLoaded)
        <div class="animate-pulse space-y-3">
            {{-- Skeleton header row --}}
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-600">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-4 py-3 border-b border-r border-gray-200 dark:border-gray-600 min-w-64">
                                <div class="h-3 bg-gray-300 dark:bg-gray-600 rounded w-24"></div>
                            </th>
                            @foreach(range(1, 6) as $i)
                                <th class="px-2 py-3 border-b border-r border-gray-200 dark:border-gray-600 min-w-28">
                                    <div class="flex flex-col items-center gap-1.5">
                                        <div class="h-3 bg-gray-300 dark:bg-gray-600 rounded w-10"></div>
                                        <div class="h-2.5 bg-gray-200 dark:bg-gray-500 rounded w-16"></div>
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(range(1, 8) as $row)
                            <tr class="border-b border-gray-200 dark:border-gray-600">
                                <td class="px-4 py-3 border-r border-gray-200 dark:border-gray-600">
                                    <div class="h-3 bg-gray-200 dark:bg-gray-600 rounded" style="width: {{ 50 + ($row * 7 % 40) }}%"></div>
                                </td>
                                @foreach(range(1, 6) as $col)
                                    <td class="px-2 py-2 text-center border-r border-gray-100 dark:border-gray-700">
                                        <div class="w-7 h-7 rounded-full bg-gray-200 dark:bg-gray-600 mx-auto"></div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    {{-- State: belum pilih layer --}}
    @elseif(! $selectedLayer)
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
        <div
            class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-600 cursor-grab active:cursor-grabbing select-none"
            x-data="{
                dragging: false,
                didDrag: false,
                startX: 0,
                scrollLeft: 0,
                onMouseDown(e) {
                    if (e.button !== 0) return;
                    this.dragging = true;
                    this.didDrag = false;
                    this.startX = e.pageX - this.$el.offsetLeft;
                    this.scrollLeft = this.$el.scrollLeft;
                },
                onMouseMove(e) {
                    if (!this.dragging) return;
                    const x = e.pageX - this.$el.offsetLeft;
                    const delta = x - this.startX;
                    if (Math.abs(delta) > 4) {
                        e.preventDefault();
                        this.didDrag = true;
                        this.$el.scrollLeft = this.scrollLeft - delta;
                    }
                },
                onMouseUp(e) {
                    this.dragging = false;
                },
                onClickCapture(e) {
                    if (this.didDrag) {
                        e.stopPropagation();
                        this.didDrag = false;
                    }
                },
                onWheel(e) {
                    if (!e.shiftKey) return;
                    e.preventDefault();
                    this.$el.scrollLeft += e.deltaY;
                },
            }"
            x-on:mousedown="onMouseDown"
            x-on:mousemove="onMouseMove"
            x-on:mouseup="onMouseUp"
            x-on:mouseleave="dragging = false"
            x-on:click.capture="onClickCapture"
            x-on:wheel.passive="false"
            x-on:wheel="onWheel"
        >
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
                                    @unless ($unit->is_active)
                                        <span class="text-[10px] font-medium uppercase tracking-wide text-gray-400">Nonaktif</span>
                                    @endunless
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
                                @php
                                    $isMapped = $this->isMapped($bookIndicator->id, $unit->id);
                                    $mappingLabel = ! $this->canEdit
                                        ? ($isMapped ? 'Dipetakan ke ' : 'Belum dipetakan ke ') . $unit->name . '. Hanya admin yang dapat mengubah pemetaan.'
                                        : ($isMapped
                                            ? 'Dipetakan ke ' . $unit->name . '. Tekan untuk menghapus pemetaan.'
                                            : 'Belum dipetakan ke ' . $unit->name . '. Tekan untuk menambah pemetaan.');
                                @endphp
                                <td class="px-2 py-2 text-center border-r border-gray-100 dark:border-gray-700">
                                    <button
                                        type="button"
                                        class="flex min-h-11 w-full cursor-pointer items-center justify-center rounded-lg transition-colors hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1 disabled:pointer-events-none disabled:opacity-50 dark:hover:bg-gray-600 dark:focus:ring-offset-gray-800"
                                        wire:click="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})"
                                        wire:loading.attr="disabled"
                                        @disabled(! $this->canEdit)
                                        wire:target="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})"
                                        aria-pressed="{{ $isMapped ? 'true' : 'false' }}"
                                        aria-label="{{ $mappingLabel }}"
                                        title="{{ $mappingLabel }}"
                                    >
                                        <span wire:loading wire:target="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})" class="flex justify-center">
                                            <svg class="animate-spin h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                        </span>
                                        <span wire:loading.remove wire:target="toggleMapping({{ $bookIndicator->id }}, {{ $unit->id }})">
                                            @if($isMapped)
                                                <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-green-500 text-white">
                                                    <x-heroicon-s-check class="w-4 h-4" />
                                                </span>
                                            @else
                                                <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gray-200 dark:bg-gray-600 text-gray-400 dark:text-gray-300">
                                                    <x-heroicon-s-minus class="w-3 h-3" />
                                                </span>
                                            @endif
                                        </span>
                                    </button>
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
