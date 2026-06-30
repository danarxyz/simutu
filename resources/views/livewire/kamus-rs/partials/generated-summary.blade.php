@php $rd = $this->rsData; @endphp
<x-filament::section heading="Konten dari Sistem">
    <x-slot name="description">Daftar Isi dan halaman indikator dibuat otomatis dari data SIMUTU.</x-slot>
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">Daftar Isi</p>
            <p class="mt-1 text-sm text-gray-700">Dibuat otomatis, mulai halaman ii.</p>
        </div>
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">INM</p>
            @if (count($rd['inm'] ?? []) > 0)
                <p class="mt-1 text-sm font-semibold text-gray-900">{{ count($rd['inm']) }} indikator</p>
            @else
                <p class="mt-1 text-sm text-warning-600">Belum ada indikator INM</p>
            @endif
        </div>
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">IMP-RS</p>
            @if (count($rd['imp_rs'] ?? []) > 0)
                <p class="mt-1 text-sm font-semibold text-gray-900">{{ count($rd['imp_rs']) }} indikator</p>
            @else
                <p class="mt-1 text-sm text-warning-600">Belum ada indikator IMP-RS</p>
            @endif
        </div>
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">IMP-Unit</p>
            @if (count($rd['imp_unit'] ?? []) > 0)
                <p class="mt-1 text-sm font-semibold text-gray-900">{{ count($rd['imp_unit']) }} unit</p>
            @else
                <p class="mt-1 text-sm text-warning-600">Belum ada pemetaan unit</p>
            @endif
        </div>
    </div>
</x-filament::section>
