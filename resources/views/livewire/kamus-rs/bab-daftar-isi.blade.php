<div>
    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">Daftar Isi</h2>

    <x-filament::callout color="info" icon="heroicon-o-information-circle" class="mb-4">
        Nomor halaman hanya tersedia di PDF yang diterbitkan.
    </x-filament::callout>

    <ul class="space-y-1 text-sm text-gray-700 dark:text-gray-300">
        <li class="font-semibold">Lembar Pengesahan</li>
        <li class="font-semibold">Kata Pengantar</li>
        <li class="font-semibold">Peraturan Direktur</li>
        <li class="font-semibold">Daftar Isi</li>

        @if($this->rsData['inm']->isNotEmpty())
        <li class="font-semibold mt-3">A. Indikator Mutu Nasional (INM)</li>
        @foreach($this->rsData['inm'] as $i => $ind)
        <li class="pl-4 text-gray-500">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
        @endforeach
        @endif

        @if($this->rsData['imp_rs']->isNotEmpty())
        <li class="font-semibold mt-3">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</li>
        @foreach($this->rsData['imp_rs'] as $i => $ind)
        <li class="pl-4 text-gray-500">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
        @endforeach
        @endif

        @if(!empty($this->rsData['imp_unit']))
        <li class="font-semibold mt-3">C. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)</li>
        @foreach($this->rsData['imp_unit'] as $unitNama => $inds)
            @if($unitNama !== 'Belum Dipetakan')
            <li class="pl-4 font-medium text-gray-600 dark:text-gray-400">{{ $unitNama }}</li>
            @foreach($inds as $i => $ind)
            <li class="pl-8 text-gray-500">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
            @endforeach
            @endif
        @endforeach
        @endif
    </ul>
</div>
