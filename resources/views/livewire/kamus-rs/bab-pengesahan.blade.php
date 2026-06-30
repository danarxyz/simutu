<div>
    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">Lembar Pengesahan</h2>

    @if($this->signers->isEmpty())
        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle">
            Penanda tangan belum diatur.
            <a href="{{ \App\Filament\Admin\Resources\SignatureRoleResource::getUrl('index') }}" class="underline font-medium">Konfigurasi di Pengaturan Tanda Tangan</a>.
        </x-filament::callout>
    @else
        <p class="text-sm text-gray-500 mb-6 italic">
            Pratinjau ini menampilkan penanda tangan yang akan ditugaskan. Tanda tangan aktual tersedia setelah diterbitkan dan ditandatangani di Antrian TTD.
        </p>
        <div class="flex gap-8 justify-center mt-8">
            @foreach($this->signers as $signer)
            <div class="text-center min-w-[200px]">
                <p class="font-medium text-sm text-gray-700 dark:text-gray-300">{{ $signer->label_jabatan }}</p>
                <div class="h-20 w-40 border-b border-gray-800 dark:border-gray-400 mx-auto my-4"></div>
                <p class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ $signer->user?->name ?? '________________________' }}</p>
            </div>
            @endforeach
        </div>
    @endif
</div>
