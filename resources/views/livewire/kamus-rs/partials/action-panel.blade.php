@if ($replacingType)
<div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
     wire:click.self="cancelReplace">
    <div class="bg-white dark:bg-gray-900 rounded-xl shadow-xl w-full max-w-md mx-4 p-6">
        <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-base mb-4">
            Ganti {{ match($replacingType) { 'cover'=>'Cover','approval'=>'Lembar Pengesahan','director_regulation'=>'Peraturan Direktur',default=>$replacingType } }}?
        </h3>
        <div class="space-y-2 text-sm text-gray-700 dark:text-gray-300">
            <p>File saat ini: <span class="font-medium">{{ $this->documents[$replacingType]?->original_name }}</span></p>
            <p>File baru: <span class="font-medium">{{ $pendingReplaceName }}</span></p>
            <p class="text-gray-500 text-xs mt-2">PDF final berikutnya akan menggunakan file baru ini. File lama tetap tersimpan di riwayat.</p>
        </div>
        <div class="flex justify-end gap-2 mt-6">
            <button wire:click="cancelReplace"
                    class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 transition">
                Batal
            </button>
            <button wire:click="confirmReplace"
                    class="px-4 py-2 text-sm font-medium bg-primary-600 hover:bg-primary-700 text-white rounded-lg transition">
                Ganti File
            </button>
        </div>
    </div>
</div>
@endif

@if ($showPublishModal)
<div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
     wire:click.self="closePublishModal">
    <div class="bg-white dark:bg-gray-900 rounded-xl shadow-xl w-full max-w-lg mx-4 p-6">
        <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-base mb-4">
            {{ $this->latestExport ? 'Terbitkan Ulang Kamus RS Tahun '.$this->book->year.'?' : 'Terbitkan Kamus RS Tahun '.$this->book->year.'?' }}
        </h3>
        <div class="space-y-3 text-sm text-gray-700 dark:text-gray-300">
            <p>PDF final akan dibuat menggunakan dokumen dan data terbaru dari SIMUTU.</p>
            <div class="rounded-md bg-gray-50 dark:bg-gray-800 p-3 text-gray-600 dark:text-gray-400 text-xs">
                Cover &rarr; Lembar Pengesahan &rarr; Daftar Isi &rarr; Peraturan Direktur &rarr; INM &rarr; IMP-RS &rarr; IMP-Unit
            </div>
            @if ($this->latestExport)
            <p class="text-gray-500 text-xs">Riwayat PDF sebelumnya tetap tersimpan di Riwayat Ekspor.</p>
            @endif
        </div>
        <div class="flex justify-end gap-2 mt-6">
            <button wire:click="closePublishModal"
                    class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 transition">
                Batal
            </button>
            <button wire:click="confirmPublish"
                    class="px-4 py-2 text-sm font-medium bg-primary-600 hover:bg-primary-700 text-white rounded-lg transition">
                {{ $this->latestExport ? 'Terbitkan Ulang' : 'Terbitkan PDF Final' }}
            </button>
        </div>
    </div>
</div>
@endif
