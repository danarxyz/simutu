<x-filament-panels::page>
    @php
        $sections = $this->sections;
        $units = $this->units;
    @endphp

    <style>
        .kamus-profil table.profil { width: 100%; border-collapse: collapse; border: 1.5px solid #111827; font-size: 12px; }
        .kamus-profil table.profil td { border: 1px solid #111827; padding: 6px 8px; vertical-align: top; line-height: 1.5; }
        .kamus-profil table.profil .lbl { width: 38%; font-weight: 600; }
        .kamus-profil table.profil .hdr td { color: #fff; font-weight: 700; text-align: center; }
        .kamus-profil table.profil thead .judul-indikator td { display: none; }
        .kamus-profil .rich p { margin: 0 0 4px; }
        .kamus-profil .rich ul, .kamus-profil .rich ol { padding-left: 18px; margin: 0; }
        .kamus-profil .rich li { margin-bottom: 2px; }
    </style>

    @if ($units->count() > 1)
        <x-filament::section>
            <x-slot name="heading">Unit</x-slot>
            <div class="flex flex-wrap gap-2">
                @foreach ($units as $unit)
                    <x-filament::button
                        wire:click="switchUnit({{ $unit->id }})"
                        :color="$unit->id === $this->selectedUnitId ? 'primary' : 'gray'"
                        size="sm"
                    >
                        {{ $unit->code }}
                    </x-filament::button>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    @if (! $this->book)
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Belum ada buku indikator yang aktif. Kamus akan tampil setelah admin mengaktifkan buku tahun berjalan.
            </p>
        </x-filament::section>
    @elseif (! $this->unit)
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Akun Anda belum terhubung ke unit mana pun. Hubungi admin untuk menghubungkannya.
            </p>
        </x-filament::section>
    @elseif ($sections === [])
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Belum ada indikator yang dipetakan ke {{ $this->unit->name }} di Buku {{ $this->book->year }}.
                Hubungi admin bila indikator unit Anda seharusnya sudah ada.
            </p>
        </x-filament::section>
    @else
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Kamus Profil Indikator Mutu {{ $this->unit->name }}, Buku {{ $this->book->year }}.
            Klik judul indikator untuk membaca profil lengkapnya.
        </p>

        @foreach ($sections as $section)
            <x-filament::section>
                <x-slot name="heading">{{ $section['letter'] }}. {{ $section['title'] }}</x-slot>
                <x-slot name="description">{{ $section['indicators']->count() }} indikator</x-slot>

                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($section['indicators'] as $i => $indicator)
                        @php $isOpen = $this->openIndicatorId === $indicator->id; @endphp

                        <div class="py-2">
                            <button
                                type="button"
                                wire:click="toggleIndicator({{ $indicator->id }})"
                                class="flex w-full items-start gap-3 text-left"
                                aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
                            >
                                <span class="text-sm font-semibold tabular-nums text-gray-400">{{ $i + 1 }}.</span>
                                <span class="flex-1 text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {{ $indicator->judul_indikator }}
                                </span>
                                @svg($isOpen ? 'heroicon-m-chevron-up' : 'heroicon-m-chevron-down', 'mt-0.5 h-4 w-4 shrink-0 text-gray-400')
                            </button>

                            @if ($isOpen)
                                <div class="kamus-profil mt-3 overflow-x-auto">
                                    @include('exports.partials.kamus-indicator-profile', [
                                        'indicator' => $indicator,
                                        'number' => $i + 1,
                                        'categoryKey' => $section['categoryKey'],
                                    ])
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach
    @endif
</x-filament-panels::page>
