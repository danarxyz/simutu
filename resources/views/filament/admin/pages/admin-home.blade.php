<x-filament-panels::page>

    @php
        $mp       = $this->monthProgress;
        $daysLeft = $mp['days_remaining'];
        $today    = \Carbon\Carbon::today();
        $allItems = $this->triageItems;

        $segera   = collect($allItems)->where('group', 'segera')->values();
        $hariIni  = collect($allItems)->where('group', 'hari_ini')->values();
        $lainnya  = collect($allItems)->where('group', 'lainnya')->values();
        $total    = count($allItems);

        $emptyUnits = collect($this->todayUnitStatus)->where('status', 'empty')->where('total', '>', 0);
    @endphp

    {{-- Deadline Banner --}}
    @if($daysLeft <= 7)
        <div class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-heroicon-m-exclamation-triangle class="h-4 w-4 flex-shrink-0 text-amber-600" aria-hidden="true" />
                <span class="text-sm text-amber-900">
                    <span class="font-semibold">Deadline input: {{ $daysLeft }} hari lagi</span>
                    <span class="text-amber-700"> · {{ $mp['deadline_date'] }}
                        @if($emptyUnits->isNotEmpty())
                            · {{ $emptyUnits->count() }} unit belum isi hari ini
                        @endif
                    </span>
                </span>
            </div>
            @if($emptyUnits->isNotEmpty())
                <a href="{{ \App\Filament\Admin\Pages\MonitoringPengisian::getUrl() }}"
                   class="flex flex-shrink-0 items-center gap-1.5 text-xs font-medium text-amber-700 hover:text-amber-900">
                    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" aria-hidden="true" />
                    Kirim Reminder WA →
                </a>
            @endif
        </div>
    @endif

    {{-- Triage Section --}}
    <div class="mb-5">
        <div class="mb-2 flex items-center gap-2">
            <span class="text-sm font-medium text-gray-800">Ada yang butuh tindakan kamu</span>
            @if($total > 0)
                <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">{{ $total }}</span>
            @endif
        </div>

        @if($total === 0)
            <div class="rounded-lg border border-gray-100 bg-white px-4 py-8 text-center text-sm text-gray-400">
                Tidak ada item yang butuh tindakan saat ini.
            </div>
        @else
            <div class="space-y-2" aria-live="polite" aria-label="Daftar triage">

                {{-- SEGERA group --}}
                @if($segera->isNotEmpty())
                    <div class="overflow-hidden rounded-lg border border-red-100">
                        {{-- Header --}}
                        <div class="flex items-center gap-2 bg-red-50 px-4 py-2">
                            <span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-red-700">Segera</span>
                            <span class="rounded-full bg-red-100 px-1.5 py-0.5 text-[10px] font-medium text-red-700">{{ $segera->count() }}</span>
                        </div>
                        {{-- Items: max 5, rest collapsed --}}
                        @foreach($segera->take(5) as $item)
                            @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                        @endforeach
                        @if($segera->count() > 5)
                            <div x-data="{ open: false }">
                                <button @click="open = !open"
                                    class="w-full px-4 py-2 text-left text-xs font-medium text-red-600 hover:bg-red-50"
                                    x-text="open ? 'Sembunyikan' : '+ {{ $segera->count() - 5 }} item lainnya'">
                                </button>
                                <div x-show="open" x-collapse>
                                    @foreach($segera->slice(5) as $item)
                                        @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- HARI INI group — collapsed by default --}}
                @if($hariIni->isNotEmpty())
                    <div x-data="{ open: false }" class="overflow-hidden rounded-lg border border-amber-100">
                        <button @click="open = !open"
                            :aria-expanded="open.toString()"
                            class="flex w-full items-center gap-2 bg-amber-50 px-4 py-2 text-left hover:bg-amber-100 transition-colors duration-100">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-amber-700">Hari ini</span>
                            <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">{{ $hariIni->count() }}</span>
                            <x-heroicon-m-chevron-right class="ml-auto h-3 w-3 text-amber-500 transition-transform duration-100" x-bind:class="open ? 'rotate-90' : ''" aria-hidden="true" />
                        </button>
                        <div x-show="open" x-collapse>
                            @foreach($hariIni as $item)
                                @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- LAINNYA group — collapsed by default --}}
                @if($lainnya->isNotEmpty())
                    <div x-data="{ open: false }" class="overflow-hidden rounded-lg border border-gray-100">
                        <button @click="open = !open"
                            :aria-expanded="open.toString()"
                            class="flex w-full items-center gap-2 bg-gray-50 px-4 py-2 text-left hover:bg-gray-100 transition-colors duration-100">
                            <span class="h-1.5 w-1.5 rounded-full bg-gray-400"></span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Lainnya</span>
                            <span class="rounded-full bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-500">{{ $lainnya->count() }}</span>
                            <x-heroicon-m-chevron-right class="ml-auto h-3 w-3 text-gray-400 transition-transform duration-100" x-bind:class="open ? 'rotate-90' : ''" aria-hidden="true" />
                        </button>
                        <div x-show="open" x-collapse>
                            @foreach($lainnya as $item)
                                @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                            @endforeach
                        </div>
                    </div>
                @endif

            </div>
        @endif
    </div>

    {{-- Grid: Pengisian + Status --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">

        {{-- Pengisian Hari Ini --}}
        <div class="lg:col-span-3">
            @php
                $units      = $this->todayUnitStatus;
                $emptyCount = collect($units)->where('status', 'empty')->where('total', '>', 0)->count();
            @endphp
            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-medium text-gray-800">Pengisian hari ini</span>
                @if($emptyCount > 0)
                    <span class="text-xs text-gray-400">{{ $emptyCount }} unit belum isi</span>
                @else
                    <span class="text-xs font-medium text-green-600">Semua unit sudah isi</span>
                @endif
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-100 bg-white">
                <div class="grid grid-cols-3 gap-1.5 p-3 sm:grid-cols-4">
                    @foreach($units as $unit)
                        @php
                            [$bg, $nameColor, $subColor, $sub] = match($unit['status']) {
                                'complete' => ['bg-green-50',  'text-green-800', 'text-green-600', $unit['filled'] . '/' . $unit['total'] . ' lengkap'],
                                'partial'  => ['bg-yellow-50', 'text-yellow-800','text-yellow-600',$unit['filled'] . '/' . $unit['total'] . ' sebagian'],
                                'empty'    => ['bg-red-50',    'text-red-800',   'text-red-600',  '0/' . $unit['total'] . ' belum'],
                                default    => ['bg-gray-50',   'text-gray-500',  'text-gray-400', 'tidak ada data'],
                            };
                        @endphp
                        <div class="{{ $bg }} rounded-md px-2 py-1.5">
                            <div class="truncate text-xs font-medium {{ $nameColor }}">{{ $unit['name'] }}</div>
                            <div class="mt-0.5 text-[10px] {{ $subColor }}">{{ $sub }}</div>
                        </div>
                    @endforeach
                </div>
                <div class="flex gap-3 border-t border-gray-50 px-3 py-2">
                    @foreach([['bg-green-50 border-green-200','Lengkap'],['bg-yellow-50 border-yellow-200','Sebagian'],['bg-red-50 border-red-200','Belum'],['bg-gray-50 border-gray-200','Tidak ada data']] as [$cls, $lbl])
                        <span class="flex items-center gap-1 text-[10px] text-gray-400">
                            <span class="inline-block h-2 w-2 rounded-sm border {{ $cls }}"></span>
                            {{ $lbl }}
                        </span>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Status Indikator + Bulan Ini --}}
        <div class="lg:col-span-2">
            @php $summary = $this->indicatorSummary; @endphp

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-medium text-gray-800">Status indikator</span>
                <span class="text-xs text-gray-400">{{ $mp['year_month'] }}</span>
            </div>

            <div class="mb-4 grid grid-cols-3 gap-2" aria-live="polite" aria-atomic="true" aria-label="Status indikator">
                <div class="rounded-lg bg-green-50 px-2 py-3 text-center">
                    <div class="text-2xl font-medium leading-none tabular-nums text-green-600">{{ $summary['tercapai'] }}</div>
                    <div class="mt-1 text-[10px] text-green-800">Tercapai</div>
                </div>
                <div class="rounded-lg border border-red-100 bg-red-50 px-2 py-3 text-center">
                    <div class="text-2xl font-medium leading-none tabular-nums text-red-600">{{ $summary['tidakTercapai'] }}</div>
                    <div class="mt-1 text-[10px] text-red-800">Tidak Tercapai</div>
                </div>
                <div class="rounded-lg bg-gray-50 px-2 py-3 text-center">
                    <div class="text-2xl font-medium leading-none tabular-nums text-gray-500">{{ $summary['belumAda'] }}</div>
                    <div class="mt-1 text-[10px] text-gray-500">Belum Ada Data</div>
                </div>
            </div>

            <div class="mb-2">
                <span class="text-sm font-medium text-gray-800">Bulan ini</span>
            </div>

            <div class="rounded-lg border border-gray-100 bg-white p-3">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs text-gray-400">Hari ke-</span>
                    <span class="text-lg font-medium tabular-nums">
                        {{ $mp['day'] }}<span class="text-xs font-normal text-gray-400">/{{ $mp['total_days'] }}</span>
                    </span>
                </div>
                <div class="mb-1.5 h-1.5 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-orange-500" style="width: {{ $mp['progress_pct'] }}%"></div>
                </div>
                <div class="text-[10px] text-gray-400">Deadline pengisian {{ $mp['deadline_month'] }}: {{ $mp['deadline_date'] }}</div>
            </div>
        </div>

    </div>

</x-filament-panels::page>
