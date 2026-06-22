{{-- $judul: string, $indicators: Collection --}}
<div>
    <x-filament::callout icon="heroicon-o-information-circle" color="info" class="mb-4">
        Profil indikator diisi otomatis dari data master.
        Untuk mengubah, buka <a href="{{ \App\Filament\Admin\Resources\IndicatorResource::getUrl('index') }}" class="underline font-medium">Indikator Mutu</a>.
    </x-filament::callout>

    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">{{ $judul }}</h2>

    @forelse($indicators as $i => $indicator)
    <div class="mb-6 border border-gray-200 rounded-lg overflow-hidden dark:border-gray-700">
        <div class="bg-gray-800 text-white px-4 py-2 text-sm font-medium">
            {{ $i + 1 }}. {{ $indicator->judul_indikator }}
        </div>
        <table class="w-full text-sm border-collapse">
            @foreach([
                'Judul Indikator'       => $indicator->judul_indikator,
                'Dimensi Mutu'          => $indicator->dimensi_mutu,
                'Jenis Indikator'       => $indicator->jenis_indikator,
                'Target Pencapaian'     => $indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : null,
                'Sumber Data'           => $indicator->sumber_data,
                'Penanggung Jawab'      => $indicator->penanggung_jawab,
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
    <div class="text-center py-12 text-gray-400">
        <x-heroicon-o-circle-stack class="w-10 h-10 mx-auto mb-3 opacity-40" />
        <p class="text-sm">Belum ada indikator di bagian ini.</p>
        <a href="{{ \App\Filament\Admin\Resources\IndicatorResource::getUrl('index') }}" class="text-primary-500 text-sm mt-2 inline-block">Kelola Indikator</a>
    </div>
    @endforelse
</div>
