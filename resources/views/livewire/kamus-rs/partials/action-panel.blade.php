@if ($replacingType)
<x-filament::modal :open="true" id="replace-confirm" width="md">
    <x-slot name="heading">Ganti {{ match($replacingType) { 'cover'=>'Cover','approval'=>'Lembar Pengesahan','director_regulation'=>'Peraturan Direktur',default=>$replacingType } }}?</x-slot>
    <div class="space-y-2 text-sm text-gray-700">
        <p>File saat ini: <span class="font-medium">{{ $this->documents[$replacingType]?->original_name }}</span></p>
        <p>File baru: <span class="font-medium">{{ $pendingReplaceName }}</span></p>
        <p class="text-gray-500">PDF final berikutnya akan menggunakan file baru ini. File lama tetap tersimpan di riwayat.</p>
    </div>
    <x-slot name="footer">
        <x-filament::button color="gray" wire:click="cancelReplace">Batal</x-filament::button>
        <x-filament::button color="primary" wire:click="confirmReplace">Ganti File</x-filament::button>
    </x-slot>
</x-filament::modal>
@endif

@if ($showPublishModal)
<x-filament::modal :open="true" id="publish-confirm" width="lg">
    <x-slot name="heading">{{ $this->latestExport ? 'Terbitkan Ulang Kamus RS Tahun '.$this->book->year.'?' : 'Terbitkan Kamus RS Tahun '.$this->book->year.'?' }}</x-slot>
    <div class="space-y-3 text-sm text-gray-700">
        <p>PDF final akan dibuat menggunakan dokumen dan data terbaru dari SIMUTU.</p>
        <div class="rounded-md bg-gray-50 p-3 text-gray-600">Cover lalu Lembar Pengesahan lalu Daftar Isi lalu Peraturan Direktur lalu INM lalu IMP-RS lalu IMP-Unit</div>
        @if ($this->latestExport) <p class="text-gray-500">Riwayat PDF sebelumnya tetap tersimpan di Riwayat Ekspor.</p> @endif
    </div>
    <x-slot name="footer">
        <x-filament::button color="gray" wire:click="closePublishModal">Batal</x-filament::button>
        <x-filament::button color="primary" wire:click="confirmPublish">{{ $this->latestExport ? 'Terbitkan Ulang' : 'Terbitkan PDF Final' }}</x-filament::button>
    </x-slot>
</x-filament::modal>
@endif
