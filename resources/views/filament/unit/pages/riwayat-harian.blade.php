<x-filament-panels::page>
    {{-- Filter bar --}}
    <x-filament::section>
        <x-slot name="heading">Filter</x-slot>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @if (count($unitOptions) > 1)
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium leading-6 text-gray-950 dark:text-white mb-1">Unit</label>
                    <select wire:model.live="selectedUnitId"
                        class="fi-select-input block w-full rounded-lg border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-primary-600 sm:text-sm sm:leading-6">
                        @foreach ($unitOptions as $opt)
                            <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-sm font-medium leading-6 text-gray-950 dark:text-white mb-1">Indikator</label>
                <select wire:model.live="selectedMappingId"
                    class="fi-select-input block w-full rounded-lg border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-primary-600 sm:text-sm sm:leading-6">
                    @foreach ($mappingOptions as $opt)
                        <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium leading-6 text-gray-950 dark:text-white mb-1">Bulan</label>
                <div class="flex gap-2">
                    <select wire:model.live="selectedMonthNum"
                        class="fi-select-input block w-full rounded-lg border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-primary-600 sm:text-sm sm:leading-6">
                        @foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $name)
                            <option value="{{ $i + 1 }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="selectedYear"
                        class="fi-select-input block w-28 rounded-lg border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-primary-600 sm:text-sm sm:leading-6">
                        @for($y = now()->year; $y >= now()->year - 3; $y--)
                            <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </div>
        </div>
    </x-filament::section>

    {{-- Table --}}
    @if (count($rows) === 0)
        <div class="bg-white rounded-xl border border-gray-200 p-12 text-center shadow-sm">
            <p class="text-gray-400 text-sm">Belum ada data untuk periode ini.</p>
        </div>
    @else
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500">Tanggal</th>
                            <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">N</th>
                            <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">D</th>
                            <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">Target</th>
                            <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">Capaian</th>
                            <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500">Status</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 hidden md:table-cell">Catatan</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 hidden md:table-cell">Diisi Oleh</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 bg-white">
                        @foreach ($rows as $row)
                            <tr class="{{ $row['filled'] ?? !$row['empty'] ? '' : 'opacity-40' }} hover:bg-gray-50 transition">
                                <td class="px-4 py-1.5 text-gray-700 text-xs">{{ $row['date'] }}</td>
                                <td class="px-4 py-1.5 text-center text-gray-700 text-xs">{{ $row['n'] }}</td>
                                <td class="px-4 py-1.5 text-center text-gray-700 text-xs">{{ $row['d'] }}</td>
                                <td class="px-4 py-1.5 text-center text-gray-500 text-xs">{{ $row['target'] ?? '—' }}</td>
                                <td class="px-4 py-1.5 text-center text-xs">
                                    @if ($row['no_patient'])
                                        <span class="text-amber-500">Tdk Ada Pasien</span>
                                    @elseif (!$row['empty'])
                                        {{ $row['capaian'] }}
                                    @else
                                        <span class="text-gray-300">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-1.5 text-center text-xs">
                                    @if ($row['status'] === 'Tercapai')
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Tercapai</span>
                                    @elseif ($row['status'] === 'Tidak Tercapai')
                                        <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">Tidak Tercapai</span>
                                    @else
                                        <span class="text-gray-300">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-1.5 text-gray-400 text-xs hidden md:table-cell">{{ $row['notes'] ?: '—' }}</td>
                                <td class="px-4 py-1.5 text-gray-400 text-xs hidden md:table-cell">{{ $row['by'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>
