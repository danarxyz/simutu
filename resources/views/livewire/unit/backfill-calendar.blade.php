<div wire:poll.30000ms class="space-y-6">

    {{-- Mapping selector --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
            Indikator
        </label>
        <select
            wire:change="selectMapping($event.target.value)"
            class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500"
        >
            <option value="">— Pilih indikator —</option>
            @foreach ($this->mappingOptions as $id => $label)
                <option value="{{ $id }}" @selected($mappingId == $id)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    {{-- Legend --}}
    <div class="flex flex-wrap gap-3 text-xs text-gray-600 px-1">
        <span class="flex items-center gap-1.5">
            <span class="size-3 rounded-full bg-green-500 inline-block"></span> Sudah diisi
        </span>
        <span class="flex items-center gap-1.5">
            <span class="size-3 rounded-full bg-amber-400 inline-block"></span> Belum diisi
        </span>
        <span class="flex items-center gap-1.5">
            <span class="size-3 rounded-full bg-gray-300 inline-block"></span> Terkunci / masa depan
        </span>
        <span class="flex items-center gap-1.5">
            <span class="size-3 rounded-full border-2 border-amber-500 bg-white inline-block"></span> Hari ini
        </span>
    </div>

    {{-- Calendar months --}}
    @foreach ($this->months as $month)
    <div class="bg-white rounded-xl border shadow-sm overflow-hidden
        {{ ! $month['is_open'] && $month['has_period'] ? 'border-red-200' : 'border-gray-200' }}">

        {{-- Month header --}}
        <div class="px-4 py-3 flex items-center justify-between
            {{ ! $month['is_open'] && $month['has_period'] ? 'bg-red-50' : 'bg-gray-50' }}
            border-b {{ ! $month['is_open'] && $month['has_period'] ? 'border-red-200' : 'border-gray-200' }}">

            <div class="flex items-center gap-2 flex-wrap">
                <span class="font-semibold text-gray-800 text-sm">{{ $month['label'] }}</span>

                @if (! $month['has_period'])
                    <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500">
                        <x-heroicon-s-minus-circle class="size-3" /> Tidak ada periode
                    </span>
                @elseif (! $month['is_open'])
                    <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">
                        <x-heroicon-s-lock-closed class="size-3" /> TERKUNCI
                    </span>
                    @if ($month['period']?->locked_at)
                        <span class="text-xs text-red-400">
                            sejak {{ \Carbon\Carbon::parse($month['period']->locked_at)->translatedFormat('d M Y, H:i') }}
                        </span>
                    @endif
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700">
                        <x-heroicon-s-lock-open class="size-3" /> Terbuka
                    </span>
                    @if ($month['period']?->open_until)
                        <span class="text-xs text-green-600">
                            s/d {{ \Carbon\Carbon::parse($month['period']->open_until)->translatedFormat('d M Y, H:i') }}
                        </span>
                    @endif
                @endif
            </div>

            @if (! $month['is_open'] && $month['has_period'] && $month['period']?->id)
                @if ($month['pending_request'])
                    <a href="{{ \App\Filament\Unit\Resources\RevisionRequestResource::getUrl('index') }}"
                       class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 px-3 py-1.5 text-xs font-bold text-white transition shadow-sm">
                        @svg('heroicon-s-clock', 'w-3.5 h-3.5')
                        Menunggu Keputusan
                    </a>
                @else
                    <a href="{{ \App\Filament\Unit\Resources\RevisionRequestResource::getUrl('create') . '?period_id=' . $month['period']->id }}"
                       class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-red-500 hover:bg-red-600 px-3 py-1.5 text-xs font-bold text-white transition shadow-sm">
                        @svg('heroicon-s-lock-open', 'w-3.5 h-3.5')
                        Ajukan Buka
                    </a>
                @endif
            @endif
        </div>

        {{-- Day of week header --}}
        <div class="grid grid-cols-7 border-b border-gray-100">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $dow)
                <div class="py-1.5 text-center text-xs font-medium text-gray-400">{{ $dow }}</div>
            @endforeach
        </div>

        {{-- Day grid --}}
        <div class="grid grid-cols-7 gap-px bg-gray-100 p-px">
            @foreach ($month['days'] as $day)
                @if ($day === null)
                    <div class="bg-white"></div>
                @else
                    @php
                        $base = 'relative flex flex-col items-center justify-center min-h-[44px] text-sm font-medium transition-colors';

                        $style = match ($day['status']) {
                            'filled'    => 'bg-white text-green-700 hover:bg-green-50 cursor-pointer',
                            'empty'     => $mappingId
                                ? 'bg-white text-amber-700 hover:bg-amber-50 cursor-pointer'
                                : 'bg-white text-gray-600',
                            'locked',
                            'no_period' => 'bg-gray-50 text-gray-300 cursor-not-allowed',
                            'future'    => 'bg-white text-gray-300 cursor-not-allowed',
                            default     => 'bg-white text-gray-500',
                        };

                        $todayRing = $day['is_today'] ? 'ring-2 ring-amber-500 ring-inset' : '';

                        $clickable = in_array($day['status'], ['filled', 'empty']) && $mappingId;
                        $href = $clickable
                            ? route('filament.unit.resources.daily-inputs.create') . '?mapping_id=' . $mappingId . '&date=' . $day['date']
                            : null;
                    @endphp

                    @if ($clickable)
                        <a href="{{ $href }}"
                           class="{{ $base }} {{ $style }} {{ $todayRing }}">
                            <span>{{ $day['day'] }}</span>
                            @if ($day['status'] === 'filled')
                                <span class="absolute bottom-1 size-1.5 rounded-full bg-green-500"></span>
                            @elseif ($day['status'] === 'empty')
                                <span class="absolute bottom-1 size-1.5 rounded-full bg-amber-400"></span>
                            @endif
                        </a>
                    @else
                        <div class="{{ $base }} {{ $style }} {{ $todayRing }}">
                            <span>{{ $day['day'] }}</span>
                            @if ($day['status'] === 'locked')
                                <span class="absolute inset-x-3 top-1/2 h-px bg-red-200 -translate-y-1/2 opacity-60"></span>
                            @endif
                        </div>
                    @endif
                @endif
            @endforeach
        </div>

        {{-- Locked month action strip --}}
        @if (! $month['is_open'] && $month['has_period'])
            <div class="px-4 py-3 bg-amber-50 border-t border-amber-100 flex items-center justify-between gap-3">
                <p class="text-xs text-amber-700">
                    Perlu input/koreksi data bulan ini?
                </p>
                <a href="{{ \App\Filament\Unit\Resources\RevisionRequestResource::getUrl('create') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors">
                    <x-heroicon-s-lock-open class="size-3" />
                    Ajukan Buka Periode
                </a>
            </div>
        @endif

        {{-- No period strip --}}
        @if (! $month['has_period'])
            <div class="px-4 py-3 bg-gray-50 border-t border-gray-100">
                <p class="text-xs text-gray-400 text-center">
                    Belum ada periode input untuk bulan ini. Hubungi admin.
                </p>
            </div>
        @endif
    </div>
    @endforeach

</div>
