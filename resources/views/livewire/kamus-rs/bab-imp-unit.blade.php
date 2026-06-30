{{-- $unitNama: string --}}
<div>
    <x-filament::callout icon="heroicon-o-information-circle" color="info" class="mb-4">
        Profil indikator diisi otomatis dari data master.
        Untuk mengubah, buka <a href="{{ \App\Filament\Admin\Resources\IndicatorResource::getUrl('index') }}" class="underline font-medium">Indikator Mutu</a>.
    </x-filament::callout>

    @php $indicators = collect($this->rsData['imp_unit'][$unitNama] ?? []); @endphp

    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">C. IMP-Unit: {{ $unitNama }}</h2>

    @forelse($indicators as $i => $indicator)
    <div class="mb-4 border border-gray-200 rounded-lg overflow-hidden dark:border-gray-700">
        <div class="bg-gray-800 text-white px-4 py-2 text-sm font-medium">
            {{ $i + 1 }}. {{ $indicator->judul_indikator }}
        </div>
        <table class="w-full text-sm border-collapse">
            @foreach([
                'Dimensi Mutu'      => $indicator->dimensi_mutu,
                'Jenis Indikator'   => $indicator->jenis_indikator,
                'Target'            => $indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : null,
                'Penanggung Jawab'  => $indicator->penanggung_jawab,
            ] as $label => $nilai)
            <tr class="border-b border-gray-100 dark:border-gray-700">
                <td class="bg-gray-50 px-3 py-2 font-medium w-2/5 text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $label }}</td>
                <td class="px-3 py-2 text-gray-900 dark:text-gray-100">
                    @if($nilai !== null)
                        {{ $nilai }}
                    @else
                        <span class="text-gray-400">-</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </table>
    </div>
    @empty
    <p class="text-gray-400 text-sm">Belum ada indikator IMP-Unit untuk unit ini.</p>
    @endforelse
</div>
