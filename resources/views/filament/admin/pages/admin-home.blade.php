<x-filament-panels::page>

    @php
        $setup = $this->setupStatus;
    @endphp

    @unless($setup['is_ready'])
        <div class="space-y-5">
            <div class="rounded-lg border border-amber-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="max-w-2xl">
                        <div class="mb-3 inline-flex items-center gap-2 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-800">
                            <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            {{ $setup['status_label'] }}
                        </div>
                        <h2 class="text-xl font-semibold tracking-normal text-gray-950">Sistem belum siap digunakan.</h2>
                        <p class="mt-2 text-sm leading-6 text-gray-600">
                            Selesaikan setup awal untuk mulai mengumpulkan data mutu rumah sakit.
                        </p>
                        <div class="mt-4 max-w-md">
                            <div class="mb-1.5 flex items-center justify-between text-xs">
                                <span class="font-medium text-gray-700">Kondisi Sistem</span>
                                <span class="text-gray-500">{{ $setup['completed_steps'] }} dari {{ $setup['total_steps'] }} langkah selesai</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                                <div class="h-full rounded-full bg-amber-500" style="width: {{ $setup['progress_percent'] }}%"></div>
                            </div>
                        </div>
                    </div>

                    @if($setup['next_action'])
                        <div class="w-full rounded-lg border border-gray-100 bg-gray-50 p-3 lg:w-64">
                            <div class="mb-2 text-xs font-medium text-gray-500">Langkah berikutnya</div>
                            <a href="{{ $setup['next_action']['url'] }}"
                               class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2">
                                <x-heroicon-m-arrow-right-circle class="h-4 w-4" aria-hidden="true" />
                                {{ $setup['next_action']['label'] }}
                            </a>
                        </div>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
                <div class="lg:col-span-3">
                    <div class="rounded-lg border border-gray-100 bg-white p-4 shadow-sm">
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Status Setup</h3>
                                <p class="mt-1 text-xs text-gray-500">Checklist ini hilang otomatis setelah sistem siap beroperasi.</p>
                            </div>
                            <span class="rounded-full bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-600">
                                {{ collect($setup['items'])->where('ready', true)->count() }}/{{ count($setup['items']) }}
                            </span>
                        </div>

                        <div class="divide-y divide-gray-100">
                            @foreach($setup['items'] as $item)
                                <div class="py-3 first:pt-0 last:pb-0">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex min-w-0 items-start gap-3">
                                        @if($item['ready'])
                                            <span class="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-green-50 text-green-600">
                                                <x-heroicon-m-check class="h-4 w-4" aria-hidden="true" />
                                            </span>
                                        @else
                                            <span class="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-red-50 text-red-500">
                                                <x-heroicon-m-x-mark class="h-4 w-4" aria-hidden="true" />
                                            </span>
                                        @endif
                                            <div class="min-w-0">
                                                <div class="truncate text-sm font-medium {{ $item['ready'] ? 'text-gray-700' : 'text-gray-950' }}">
                                                    {{ $item['label'] }}
                                                </div>
                                                <div class="mt-0.5 text-xs leading-5 text-gray-500">{{ $item['summary'] }}</div>

                                                @if(! $item['ready'] && count($item['dependencies']) > 0)
                                                    <div class="mt-2 rounded-md bg-gray-50 px-3 py-2">
                                                        <div class="mb-1 text-[11px] font-medium uppercase tracking-wide text-gray-400">Membutuhkan</div>
                                                        <div class="flex flex-wrap gap-1.5">
                                                            @foreach($item['dependencies'] as $dependency => $ready)
                                                                <span class="inline-flex items-center gap-1 rounded-full bg-white px-2 py-1 text-xs {{ $ready ? 'text-green-700 ring-1 ring-green-100' : 'text-red-700 ring-1 ring-red-100' }}">
                                                                    @if($ready)
                                                                        <x-heroicon-m-check class="h-3 w-3" aria-hidden="true" />
                                                                    @else
                                                                        <x-heroicon-m-x-mark class="h-3 w-3" aria-hidden="true" />
                                                                    @endif
                                                                    {{ $dependency }}
                                                                </span>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex flex-shrink-0 flex-col items-end gap-1">
                                            <span class="text-xs {{ $item['ready'] ? 'text-green-600' : 'text-red-600' }}">
                                                {{ $item['ready'] ? 'Selesai' : 'Belum' }}
                                            </span>
                                            <span class="text-xs text-gray-400">{{ $item['metric'] }}</span>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="rounded-lg border border-gray-100 bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Yang masih diperlukan</h3>
                                <p class="mt-1 text-xs text-gray-500">Perkiraan waktu selesai setup: {{ $setup['estimated_minutes'] }} menit.</p>
                            </div>
                            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700">
                                {{ count($setup['remaining_items']) }} item
                            </span>
                        </div>

                        <div class="mt-4 space-y-3">
                            @foreach($setup['remaining_items'] as $item)
                                <div class="rounded-lg border border-gray-100 bg-gray-50 p-3">
                                    <div class="flex items-start gap-2.5">
                                        <x-heroicon-m-exclamation-circle class="mt-0.5 h-4 w-4 flex-shrink-0 text-amber-600" aria-hidden="true" />
                                        <div class="min-w-0">
                                            <div class="text-sm font-medium text-gray-900">{{ $item['label'] }}</div>
                                            <div class="mt-0.5 text-xs text-gray-500">{{ $item['metric'] }}</div>
                                            @if(count($item['blocked_by']) > 0)
                                                <div class="mt-2 text-xs text-gray-500">
                                                    Belum tersedia karena: <span class="font-medium text-gray-700">{{ implode(', ', $item['blocked_by']) }}</span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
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
                            @foreach($hariIni->take(5) as $item)
                                @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                            @endforeach
                            @if($hariIni->count() > 5)
                                <div x-data="{ openMore: false }">
                                    <button @click="openMore = !openMore"
                                        class="w-full px-4 py-2 text-left text-xs font-medium text-amber-600 hover:bg-amber-50"
                                        x-text="openMore ? 'Sembunyikan' : '+ {{ $hariIni->count() - 5 }} item lainnya'">
                                    </button>
                                    <div x-show="openMore" x-collapse>
                                        @foreach($hariIni->slice(5) as $item)
                                            @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                                        @endforeach
                                    </div>
                                </div>
                            @endif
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
                            @foreach($lainnya->take(5) as $item)
                                @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                            @endforeach
                            @if($lainnya->count() > 5)
                                <div x-data="{ openMore: false }">
                                    <button @click="openMore = !openMore"
                                        class="w-full px-4 py-2 text-left text-xs font-medium text-gray-500 hover:bg-gray-50"
                                        x-text="openMore ? 'Sembunyikan' : '+ {{ $lainnya->count() - 5 }} item lainnya'">
                                    </button>
                                    <div x-show="openMore" x-collapse>
                                        @foreach($lainnya->slice(5) as $item)
                                            @include('filament.admin.pages.partials.triage-item', ['item' => $item])
                                        @endforeach
                                    </div>
                                </div>
                            @endif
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
    @endunless

</x-filament-panels::page>
