<div class="space-y-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-semibold text-gray-900">Kamus RS Tahun {{ $this->book->year }}</h2>
            <p class="mt-1 text-sm text-gray-500">Siapkan dokumen pendukung, pratinjau PDF final, lalu terbitkan Kamus Mutu RS.</p>
        </div>
        @unless ($this->isReadOnly)
        <div class="flex flex-col items-end gap-2 shrink-0">
            <div class="flex gap-2">
                @if ($this->isReadyToPublish)
                <x-filament::button color="gray" wire:click="previewGabungan" wire:loading.attr="disabled" wire:target="previewGabungan">
                    <span wire:loading.remove wire:target="previewGabungan">Preview PDF Final</span>
                    <span wire:loading wire:target="previewGabungan">Sedang membuat preview...</span>
                </x-filament::button>
                @endif
                <x-filament::button
                    color="primary"
                    wire:click="openPublishModal"
                    :disabled="! $this->isReadyToPublish || $this->hasProcessingExport"
                >
                    @if ($this->hasProcessingExport) Sedang Diproses...
                    @elseif ($this->latestExport) Terbitkan Ulang
                    @else Terbitkan PDF Final
                    @endif
                </x-filament::button>
            </div>
            @if ($previewUrl)
            <div class="flex items-center gap-2 rounded-lg bg-success-50 border border-success-200 px-3 py-2 text-sm">
                <x-filament::icon icon="heroicon-o-document-check" class="w-4 h-4 text-success-600" />
                <span class="text-success-700">Preview siap.</span>
                <a href="{{ $previewUrl }}" target="_blank" class="font-medium text-success-800 underline hover:no-underline">
                    Buka PDF &rarr;
                </a>
            </div>
            @endif
        </div>
        @endunless
    </div>

    @if ($this->isReadOnly)
    <x-filament::section>
        <p class="text-sm text-gray-600">
            @if ($this->book->status->value === 'archived')
                Buku ini telah diarsipkan. Dokumen dan PDF final hanya dapat dilihat.
            @else
                Anda memiliki akses baca. Perubahan dokumen hanya dapat dilakukan oleh admin.
            @endif
        </p>
    </x-filament::section>
    @endif

    @if ($this->isReadyToPublish)
    <x-filament::section>
        <p class="text-sm font-medium text-success-700">Kamus RS siap diterbitkan. Semua dokumen upload tersedia.</p>
    </x-filament::section>
    @else
    <x-filament::section>
        <p class="text-sm font-medium text-warning-700">Belum siap diterbitkan. Lengkapi dokumen upload di bawah.</p>
        @if (count($this->missingDocuments))
        <p class="mt-1 text-sm text-gray-500">Belum diunggah: {{ implode(', ', $this->missingDocuments) }}</p>
        @endif
    </x-filament::section>
    @endif

    <x-filament::section heading="Urutan PDF Final">
        <p class="text-sm text-gray-500">Cover, Lembar Pengesahan, dan Peraturan Direktur berasal dari file yang diunggah. Daftar Isi dan halaman indikator dibuat otomatis.</p>
        <div class="mt-2 flex flex-wrap gap-2 items-center text-sm text-gray-700">
            @foreach (['Cover', 'Lembar Pengesahan', 'Daftar Isi', 'Peraturan Direktur', 'INM', 'IMP-RS', 'IMP-Unit'] as $i => $lbl)
                @if ($i > 0)<span class="text-gray-400">lalu</span>@endif
                <span class="rounded-md bg-gray-100 px-2 py-0.5 font-medium">{{ $lbl }}</span>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Dokumen dari Upload">
        <x-slot name="description">File berikut akan digabung apa adanya ke PDF final.</x-slot>
        <div class="divide-y divide-gray-100">
            @foreach ([
                ['cover', 'tmpCover', 'Cover', 'Halaman pertama PDF final.'],
                ['approval', 'tmpApproval', 'Lembar Pengesahan', 'Dalam daftar isi, bagian ini direferensikan sebagai halaman i.'],
                ['director_regulation', 'tmpDirectorReg', 'Peraturan Direktur', 'Dalam daftar isi ditampilkan tanpa nomor halaman. Sistem tidak menambahkan nomor halaman ke file ini.'],
            ] as [$type, $tmpProp, $label, $desc])
                @include('livewire.kamus-rs.partials.upload-slot', compact('type', 'tmpProp', 'label', 'desc'))
            @endforeach
        </div>
    </x-filament::section>

    @include('livewire.kamus-rs.partials.generated-summary')
    @include('livewire.kamus-rs.partials.action-panel')
</div>
