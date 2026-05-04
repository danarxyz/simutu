<x-filament-panels::page wire:poll.30000ms="refreshCalendar">
    {{-- FILAMENT-STYLE SELECT WITH ACTIVE BACKGROUND --}}
    @if(count($userUnits) > 1 && ! $selectedDate)
        <div class="mb-2 -mt-6">
            <label class="block text-sm font-medium leading-6 text-gray-950 dark:text-white mb-2 ml-1">Unit Kerja Aktif</label>

            <x-filament::dropdown placement="bottom-start" teleport width="full">
                <x-slot name="trigger">
                    {{-- Trigger designed to look EXACTLY like a Filament Select Field --}}
                    <div class="fi-input-wrp flex rounded-lg shadow-sm ring-1 ring-inset ring-gray-300 focus-within:ring-2 focus-within:ring-primary-600 bg-white dark:bg-white/5 transition duration-75">
                        <div class="flex-1 min-w-0">
                            <button type="button" class="flex w-full items-center justify-between px-3 py-2 text-sm text-gray-900 dark:text-white">
                                <span class="truncate font-medium">
                                    {{ collect($userUnits)->firstWhere('id', $selectedUnitId)['label'] ?? 'Pilih Unit' }}
                                </span>
                                <x-filament::icon
                                    icon="heroicon-m-chevron-down"
                                    class="h-5 w-5 text-gray-400 shrink-0 ml-2"
                                />
                            </button>
                        </div>
                    </div>
                </x-slot>

                <x-filament::dropdown.list>
                    @foreach($userUnits as $u)
                        @if($selectedUnitId !== $u['id'])
                            <x-filament::dropdown.list.item
                                wire:click="switchUnit({{ $u['id'] }})"
                                x-on:click="close()"
                                class="py-2.5"
                            >
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-200">
                                    {{ $u['label'] }}
                                </span>
                            </x-filament::dropdown.list.item>
                        @endif
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        </div>
    @endif

    {{-- STATE 1: Kalender --}}
    @if(! $selectedDate)
        {{-- Locked action strip --}}
        @if (! $currentPeriodOpen)
            <div class="mb-4 px-4 py-3 bg-amber-50 border border-amber-200 rounded-xl flex items-center justify-between gap-3 shadow-sm">
                <div class="flex items-start gap-3">
                    <div class="shrink-0 mt-0.5 text-amber-600">
                        @svg('heroicon-s-exclamation-triangle', 'w-5 h-5')
                    </div>
                    <p class="text-sm text-amber-800 leading-snug font-medium">
                        Periode ini terkunci. Perlu input atau koreksi data?<br>
                        <span class="text-xs text-amber-600 font-normal">Silakan ajukan permintaan ke admin untuk membuka kembali akses input.</span>
                    </p>
                </div>
                <a href="{{ \App\Filament\Unit\Resources\RevisionRequestResource::getUrl('create') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 px-4 py-2 text-xs font-bold text-white transition shadow-sm">
                    @svg('heroicon-s-lock-open', 'w-4 h-4')
                    Ajukan Buka
                </a>
            </div>
        @endif

        {{-- GRACE PERIOD BANNER --}}
        @if($deadlineHints)
            @php $hint = $deadlineHints[0]; @endphp
            <div class="mb-4 rounded-xl border p-4 shadow-sm
                {{ $hint['urgent'] ? 'bg-red-50 border-red-200' : 'bg-amber-50 border-amber-200' }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div class="shrink-0 mt-0.5 {{ $hint['urgent'] ? 'text-red-500' : 'text-amber-500' }}">
                            @svg('heroicon-s-clock', 'w-5 h-5')
                        </div>
                        <div>
                            <p class="text-sm font-bold {{ $hint['urgent'] ? 'text-red-800' : 'text-amber-800' }}">
                                Grace Period {{ $hint['prevMonthName'] }} — {{ $hint['label'] }}
                            </p>
                            <p class="text-xs mt-0.5 {{ $hint['urgent'] ? 'text-red-600' : 'text-amber-600' }}">
                                Data terisi: {{ $hint['filledDays'] }} / {{ $hint['totalDays'] }} hari.
                                Segera lengkapi sebelum periode dikunci otomatis.
                            </p>
                        </div>
                    </div>
                    <button wire:click="goToPrevMonth"
                        class="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white transition shadow-sm
                            {{ $hint['urgent'] ? 'bg-red-500 hover:bg-red-600' : 'bg-amber-500 hover:bg-amber-600' }}">
                        @svg('heroicon-s-arrow-left', 'w-3 h-3')
                        Lihat Bulan Lalu
                    </button>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
            {{-- Header: nav + label + status badge --}}
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 bg-white">
                <button wire:click="prevMonth" class="p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition">
                    @svg('heroicon-o-chevron-left', 'w-5 h-5')
                </button>

                <div class="flex flex-col items-center gap-1">
                    <span class="font-semibold text-gray-800 capitalize">{{ $monthLabel }}</span>
                    @if (! $currentPeriodOpen)
                        <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">
                            @svg('heroicon-s-lock-closed', 'w-3 h-3')
                            TERKUNCI
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700">
                            @svg('heroicon-s-lock-open', 'w-3 h-3')
                            Terbuka
                        </span>
                    @endif
                </div>

                @php
                    $isFutureMonth = \Illuminate\Support\Carbon::parse($currentMonth . '-01')->addMonth()->isFuture();
                @endphp
                <button
                    wire:click="nextMonth"
                    @if($isFutureMonth) disabled @endif
                    class="p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition disabled:opacity-20 disabled:cursor-default">
                    @svg('heroicon-o-chevron-right', 'w-5 h-5')
                </button>
            </div>

            <div class="grid grid-cols-7 border-b border-gray-100">
                @foreach(['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $h)
                    <div class="text-center text-xs font-medium text-gray-400 py-2">{{ $h }}</div>
                @endforeach
            </div>

            <div class="grid grid-cols-7 gap-1 p-2 {{ $currentPeriodOpen ? '' : 'opacity-50' }}">
                @foreach($calendarDays as $day)
                    @if($day === null)
                        <div></div>
                    @else
                        <button
                            wire:click="selectDate('{{ $day['date'] }}')"
                            class="{{ $day['cellClass'] }}"
                            @if($day['disabled']) disabled @endif
                        >
                            {{ $day['day'] }}
                            @if($day['dotColor'])
                                <span class="mt-1 w-1.5 h-1.5 rounded-full {{ $day['dotColor'] }}"></span>
                            @endif
                        </button>
                    @endif
                @endforeach
            </div>

            {{-- Legend --}}
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 border-t border-gray-100 text-xs text-gray-500">
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500"></span> Lengkap</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-amber-400"></span> Sebagian</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-sky-400"></span> Tdk Ada Pasien</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-gray-300"></span> Kosong</span>
            </div>
        </div>

    {{-- STATE 2: List indikator --}}
    @elseif(! $selectedMappingId)
        <div class="space-y-3">
            <div class="flex items-center gap-3">
                <button wire:click="backToCalendar" class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700 transition">
                    @svg('heroicon-o-arrow-left', 'w-4 h-4')
                    Kembali
                </button>
                <span class="text-sm font-semibold text-gray-700">
                    {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('dddd, D MMMM YYYY') }}
                </span>
            </div>

            @forelse($inputs as $mappingId => $input)
                @php
                    $hasEntry    = $input['n'] !== '' || $input['d'] !== '';
                    $isNoPatient = $input['no_patient'] ?? false;
                    $capaianFmt  = $input['capaian'] !== null
                        ? rtrim(rtrim(number_format($input['capaian'], 2, '.', ''), '0'), '.') . '%'
                        : ($isNoPatient ? 'Tdk Ada Pasien' : '—');
                    $targetFmt  = $input['target'] !== null
                        ? (($input['target_type'] === 'minimize' ? '≤' : '≥') . ' ' . rtrim(rtrim(number_format($input['target'], 2, '.', ''), '0'), '.') . '%')
                        : null;
                @endphp
                <button wire:click="selectMapping({{ $mappingId }})"
                    class="w-full text-left bg-white rounded-xl border border-gray-200 px-4 py-3 flex items-center justify-between hover:bg-gray-50 transition shadow-sm">
                    <div class="flex-1 min-w-0">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{{ $input['unit'] }}</p>
                        <p class="text-sm font-medium text-gray-800 leading-snug truncate">{{ $input['judul'] }}</p>
                        {{-- Target row --}}
                        <div class="flex items-center gap-2 mt-1.5 flex-wrap">
                            @if ($targetFmt)
                                <span class="text-xs text-gray-500">Target: <span class="font-semibold text-gray-700">{{ $targetFmt }}</span></span>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-3 shrink-0 ml-3">
                        <div class="text-right">
                            <p class="text-lg font-semibold leading-none {{ $isNoPatient ? 'text-sky-500' : ($input['status'] === 'Tercapai' ? 'text-emerald-600' : ($input['status'] === 'Tidak Tercapai' ? 'text-red-600' : 'text-gray-700')) }}">
                                {{ $capaianFmt }}
                            </p>
                            @if($hasEntry && ! $isNoPatient)
                                <p class="text-[10px] text-gray-400 mt-1 font-medium">{{ $input['n'] ?: '0' }} / {{ $input['d'] ?: '0' }}</p>
                            @endif
                        </div>
                        @php
                            $dotColor = match(true) {
                                ! $hasEntry  => 'bg-gray-300',
                                $isNoPatient => 'bg-sky-400',
                                $input['status'] === 'Tercapai'       => 'bg-emerald-500',
                                $input['status'] === 'Tidak Tercapai' => 'bg-red-500',
                                default      => 'bg-gray-300',
                            };
                        @endphp
                        <span class="w-3 h-3 rounded-full {{ $dotColor }} shadow-sm"></span>
                        @svg('heroicon-o-chevron-right', 'w-5 h-5 text-gray-400')
                    </div>
                </button>
            @empty
                <p class="text-center py-12 text-gray-400 text-sm">Tidak ada indikator untuk unit Anda.</p>
            @endforelse
        </div>

    {{-- STATE 3: Form satu indikator --}}
    @else
        @php
            $input      = $inputs[$selectedMappingId];
            $capaianFmt = $input['capaian'] !== null
                ? rtrim(rtrim(number_format($input['capaian'], 2, '.', ''), '0'), '.') . '%'
                : null;
            $targetFmt  = $input['target'] !== null
                ? (($input['target_type'] === 'minimize' ? '≤' : '≥') . ' ' . rtrim(rtrim(number_format($input['target'], 2, '.', ''), '0'), '.') . '%')
                : null;
        @endphp
        <div class="space-y-4">
            <div class="flex items-center gap-3">
                <button wire:click="backToIndicators" class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700 transition">
                    @svg('heroicon-o-arrow-left', 'w-4 h-4')
                    Kembali
                </button>
                <span class="text-sm font-semibold text-gray-700">
                    {{ \Carbon\Carbon::parse($selectedDate)->isoFormat('D MMMM YYYY') }}
                </span>
            </div>

            {{-- Capaian + target card --}}
            @if ($capaianFmt || $targetFmt)
                <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                    <p class="text-xs text-gray-400 uppercase tracking-wide mb-2">Capaian Hari Ini</p>
                    <div class="flex items-end justify-between gap-3">
                        <div>
                            <span class="text-2xl font-bold {{ $input['status'] === 'Tercapai' ? 'text-emerald-600' : ($input['status'] === 'Tidak Tercapai' ? 'text-red-600' : 'text-gray-700') }}">
                                {{ $capaianFmt ?? '—' }}
                            </span>
                            @if ($targetFmt)
                                <span class="ml-2 text-xs text-gray-400">Target {{ $targetFmt }}</span>
                            @endif
                        </div>
                        @if ($input['status'])
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold
                                {{ $input['status'] === 'Tercapai' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">
                                {{ $input['status'] }}
                            </span>
                        @endif
                    </div>
                </div>
            @endif

            <div class="bg-white rounded-xl border border-gray-200 p-4 space-y-3 shadow-sm">
                <div>
                    <p class="text-xs text-gray-400 uppercase tracking-wide">{{ $input['unit'] }}</p>
                    <p class="text-sm font-medium text-gray-800 leading-snug">{{ $input['judul'] }}</p>
                </div>

                {{-- No-patient toggle --}}
                @php $isNoPatient = (bool)($inputs[$selectedMappingId]['no_patient'] ?? false); @endphp
                <label class="flex items-center gap-3 cursor-pointer select-none py-2 px-3 rounded-xl border-2 transition
                    {{ $isNoPatient ? 'border-sky-300 bg-sky-50' : 'border-gray-100 hover:border-sky-200 hover:bg-sky-50' }}"
                    wire:click="$set('inputs.{{ $selectedMappingId }}.no_patient', {{ $isNoPatient ? 'false' : 'true' }})">
                    <div class="relative shrink-0">
                        <div class="w-10 h-5 rounded-full transition {{ $isNoPatient ? 'bg-sky-500' : 'bg-gray-200' }}"></div>
                        <div class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform {{ $isNoPatient ? 'translate-x-5' : '' }}"></div>
                    </div>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">Tidak Ada Pasien</p>
                        <p class="text-xs text-gray-400">Data disimpan sebagai N=0, D=0 — tidak ikut perhitungan capaian</p>
                    </div>
                </label>

                <div wire:show="!{{ json_encode($isNoPatient) }}" class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-2">Numerator (N)</label>
                        <input type="number" min="0" step="any" inputmode="decimal"
                            wire:model="inputs.{{ $selectedMappingId }}.n"
                            class="w-full rounded-xl border-2 border-gray-200 p-4 text-lg font-bold focus:border-primary-500 focus:ring-4 focus:ring-primary-100 transition shadow-sm"
                            placeholder="0">
                        @error("inputs.{$selectedMappingId}.n")
                            <p class="mt-2 text-xs text-danger-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-2">Denominator (D)</label>
                        <input type="number" min="0" step="any" inputmode="decimal"
                            wire:model="inputs.{{ $selectedMappingId }}.d"
                            class="w-full rounded-xl border-2 border-gray-200 p-4 text-lg font-bold focus:border-primary-500 focus:ring-4 focus:ring-primary-100 transition shadow-sm"
                            placeholder="0">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-600 mb-2">Catatan (opsional)</label>
                    <textarea wire:model="inputs.{{ $selectedMappingId }}.notes" rows="2"
                        class="w-full rounded-xl border-2 border-gray-200 p-4 text-sm focus:border-primary-500 focus:ring-4 focus:ring-primary-100 transition shadow-sm"
                        placeholder="Tambahkan keterangan jika diperlukan..."></textarea>
                </div>
            </div>

            <button wire:click="saveOne({{ $selectedMappingId }})" wire:loading.attr="disabled"
                wire:target="saveOne({{ $selectedMappingId }})"
                class="w-full bg-primary-600 hover:bg-primary-700 disabled:opacity-60 text-white font-medium rounded-xl py-3 text-sm transition shadow-md">
                <span wire:loading.remove wire:target="saveOne({{ $selectedMappingId }})">Simpan</span>
                <span wire:loading wire:target="saveOne({{ $selectedMappingId }})">Menyimpan...</span>
            </button>
        </div>
    @endif
</x-filament-panels::page>
