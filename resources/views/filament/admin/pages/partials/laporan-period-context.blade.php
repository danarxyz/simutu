@php
    $periodeAwal = \Carbon\Carbon::create($defaultReportPeriod['year'], $defaultReportPeriod['month'], 1)
        ->locale('id')->translatedFormat('F Y');
@endphp
<div class="flex flex-col gap-2 rounded-lg border border-gray-200 bg-white px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="text-sm font-semibold text-gray-900">Periode rekomendasi laporan</p>
        <p class="mt-0.5 text-sm leading-5 text-gray-600">Periode rekomendasi dipilih saat semua unit pemilik indikator sudah tervalidasi. Periode berjalan tetap bisa dipilih dan mungkin belum lengkap.</p>
    </div>
    <span class="inline-flex w-fit items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold {{ $defaultReportPeriod['complete'] ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-amber-800' }}">
        @if($defaultReportPeriod['complete'])
            <x-heroicon-s-check-circle class="h-4 w-4" aria-hidden="true" />
            Terakhir tervalidasi: {{ $periodeAwal }}
        @else
            <x-heroicon-s-exclamation-triangle class="h-4 w-4" aria-hidden="true" />
            Belum ada periode yang seluruh unitnya tervalidasi
        @endif
    </span>
</div>
