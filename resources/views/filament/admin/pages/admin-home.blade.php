<x-filament-panels::page>

    {{-- Deadline Banner --}}
    @php
        $mp       = $this->monthProgress;
        $daysLeft = $mp['days_remaining'];
        $today    = \Carbon\Carbon::today();
        $emptyUnits = collect($this->todayUnitStatus)->where('status', 'empty')->where('total', '>', 0);
    @endphp

    @if($daysLeft <= 7)
        <div class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-heroicon-m-exclamation-triangle class="h-4 w-4 flex-shrink-0 text-amber-600" />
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
                <button
                    class="flex flex-shrink-0 items-center gap-1.5 text-xs font-medium text-amber-700 hover:text-amber-900"
                    title="Kirim reminder WhatsApp ke semua unit yang belum isi"
                >
                    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" />
                    Kirim Reminder WA →
                </button>
            @endif
        </div>
    @endif

    {{-- Greeting --}}
    <p class="mb-4 text-sm text-gray-500">
        Selamat {{ $today->hour < 11 ? 'pagi' : ($today->hour < 15 ? 'siang' : ($today->hour < 18 ? 'sore' : 'malam')) }},
        {{ explode(' ', auth()->user()->name)[0] }}.
    </p>

    {{-- Triage Section --}}
    @php $triage = $this->triageItems; @endphp

    <div class="mb-5">
        <div class="mb-2 flex items-center gap-2">
            <span class="text-sm font-medium text-gray-800">Ada yang butuh tindakan kamu</span>
            @if(count($triage) > 0)
                <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
                    {{ count($triage) }}
                </span>
            @endif
        </div>

        @if(count($triage) === 0)
            <div class="rounded-lg border border-gray-100 bg-white px-4 py-8 text-center text-sm text-gray-400">
                Tidak ada item yang butuh tindakan saat ini.
            </div>
        @else
            <div class="overflow-hidden rounded-lg border border-gray-100 bg-white">
                @foreach($triage as $item)
                    <div class="triage-{{ $item['type'] }} flex items-start gap-3 px-4 py-3">
                        {{-- Urgency dot --}}
                        <div class="mt-1.5 h-1.5 w-1.5 flex-shrink-0 rounded-full
                            {{ $item['type'] === 'urgent' ? 'bg-red-600' : 'bg-amber-500' }}">
                        </div>

                        {{-- Content --}}
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium text-gray-900">{{ $item['title'] }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">{{ $item['subtitle'] }}</div>
                        </div>

                        {{-- Action --}}
                        <div class="flex flex-shrink-0 items-center gap-3">
                            <span class="text-xs font-medium {{ $item['type'] === 'urgent' ? 'text-red-600' : 'text-amber-600' }}">
                                {{ $item['label'] }}
                            </span>

                            @if($item['action_type'] === 'link')
                                <a href="{{ $item['action_url'] }}"
                                   class="text-xs font-medium text-brand-600 hover:text-brand-700">
                                    {{ $item['action_label'] }}
                                </a>
                            @elseif($item['action_type'] === 'wa')
                                <button
                                    class="flex items-center gap-1 rounded-md border border-green-200 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-100"
                                    title="{{ $item['action_label'] }} ke {{ $item['title'] }}"
                                >
                                    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" />
                                    {{ $item['action_label'] }}
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Grid: Pengisian + Status --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">

        {{-- Pengisian Hari Ini (3/5 width) --}}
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
                    <span class="text-xs text-green-600 font-medium">Semua unit sudah isi</span>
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

                {{-- Legend --}}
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

        {{-- Status Indikator + Bulan Ini (2/5 width) --}}
        <div class="lg:col-span-2">
            @php $summary = $this->indicatorSummary; @endphp

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-medium text-gray-800">Status indikator</span>
                <span class="text-xs text-gray-400">{{ $mp['year_month'] }}</span>
            </div>

            <div class="mb-4 grid grid-cols-3 gap-2">
                <div class="rounded-lg bg-green-50 px-2 py-3 text-center">
                    <div class="text-2xl font-medium leading-none text-green-600">{{ $summary['tercapai'] }}</div>
                    <div class="mt-1 text-[10px] text-green-800">Tercapai</div>
                </div>
                <div class="rounded-lg border border-red-100 bg-red-50 px-2 py-3 text-center">
                    <div class="text-2xl font-medium leading-none text-red-600">{{ $summary['tidakTercapai'] }}</div>
                    <div class="mt-1 text-[10px] text-red-800">Tidak Tercapai</div>
                </div>
                <div class="rounded-lg bg-gray-50 px-2 py-3 text-center">
                    <div class="text-2xl font-medium leading-none text-gray-500">{{ $summary['belumAda'] }}</div>
                    <div class="mt-1 text-[10px] text-gray-500">Belum Ada Data</div>
                </div>
            </div>

            {{-- Month Progress --}}
            <div class="mb-2 flex items-center justify-between">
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
                    <div class="h-full rounded-full bg-brand-500" style="width: {{ $mp['progress_pct'] }}%"></div>
                </div>
                <div class="text-[10px] text-gray-400">Deadline: {{ $mp['deadline_date'] }}</div>

                @if(isset($this->indicatorSummary))
                    <div class="mt-2 border-t border-gray-50 pt-2">
                        {{-- Could add delta vs last month here later --}}
                    </div>
                @endif
            </div>
        </div>

    </div>

</x-filament-panels::page>
