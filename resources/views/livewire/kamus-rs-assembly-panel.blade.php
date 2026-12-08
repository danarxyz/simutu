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
                    :title="$this->hasProcessingExport ? 'Penerbitan kamus untuk buku ini sedang berjalan. Tunggu sampai selesai.' : (! $this->isReadyToPublish ? 'Lengkapi dokumen upload terlebih dahulu' : '')"
                >
                    {{ $this->hasProcessingExport ? 'Sedang diproses...' : 'Terbitkan PDF Final' }}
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
    <div class="flex items-start gap-3 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
        <x-filament::icon icon="heroicon-o-lock-closed" class="mt-0.5 h-5 w-5 shrink-0 text-gray-400 dark:text-gray-500" />
        <p class="text-sm text-gray-600 dark:text-gray-300">
            @if ($this->book->status->value === 'archived')
                Buku ini telah diarsipkan. Dokumen dan PDF final hanya dapat dilihat.
            @else
                Anda memiliki akses baca. Perubahan dokumen hanya dapat dilakukan oleh admin.
            @endif
        </p>
    </div>
    @endif

    @if ($this->isReadyToPublish)
    <div class="flex items-center gap-3 rounded-xl border border-success-200 bg-success-50 px-4 py-3 dark:border-success-800 dark:bg-success-950/20">
        <x-filament::icon icon="heroicon-s-check-circle" class="h-5 w-5 shrink-0 text-success-600 dark:text-success-400" />
        <p class="text-sm font-medium text-success-800 dark:text-success-300">Semua dokumen tersedia. Kamus RS siap diterbitkan.</p>
    </div>
    @else
    <div class="flex items-start gap-3 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 dark:border-warning-800 dark:bg-warning-950/20">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mt-0.5 h-5 w-5 shrink-0 text-warning-600 dark:text-warning-400" />
        <div>
            <p class="text-sm font-medium text-warning-800 dark:text-warning-300">Belum siap diterbitkan</p>
            @if (count($this->missingDocuments))
            <p class="mt-0.5 text-sm text-warning-700 dark:text-warning-400">Belum diunggah: {{ implode(', ', $this->missingDocuments) }}</p>
            @endif
        </div>
    </div>
    @endif

    {{-- Status penerbitan terakhir --}}
    @if ($this->latestExport)
    @php
        $export = $this->latestExport;
        $isReady      = $export->status === \App\Enums\ExportStatus::Ready;
        $isProcessing = in_array($export->status, [\App\Enums\ExportStatus::Processing, \App\Enums\ExportStatus::Rendering]);
        $isFailed     = $export->status === \App\Enums\ExportStatus::Failed;
    @endphp
    <div
        @if ($this->hasProcessingExport) wire:poll.4000ms @endif
        @class([
            'rounded-xl border px-4 py-4 text-sm',
            'border-success-200 bg-success-50 dark:border-success-800 dark:bg-success-950/20' => $isReady,
            'border-blue-200 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/20'             => $isProcessing,
            'border-danger-200 bg-danger-50 dark:border-danger-800 dark:bg-danger-950/20'     => $isFailed,
        ])
    >
        <div class="flex items-start gap-3">
            @if ($isReady)
                <x-filament::icon icon="heroicon-o-check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-success-600 dark:text-success-400" />
            @elseif ($isProcessing)
                <x-filament::loading-indicator class="mt-0.5 h-5 w-5 shrink-0 text-blue-600 dark:text-blue-400" />
            @else
                <x-filament::icon icon="heroicon-o-x-circle" class="mt-0.5 h-5 w-5 shrink-0 text-danger-600 dark:text-danger-400" />
            @endif

            <div class="min-w-0 flex-1">
                @if ($isReady)
                    <p class="font-semibold text-success-800 dark:text-success-300">PDF final tersedia</p>
                    <p class="mt-0.5 text-success-700 dark:text-success-400">Diterbitkan {{ $export->created_at->diffForHumans() }}.</p>
                @elseif ($isProcessing)
                    <p class="font-semibold text-blue-800 dark:text-blue-300">Sedang diproses...</p>
                    <p class="mt-0.5 text-blue-700 dark:text-blue-400">Dimulai {{ $export->created_at->diffForHumans() }}. Halaman ini otomatis diperbarui.</p>
                @else
                    <p class="font-semibold text-danger-800 dark:text-danger-300">Penerbitan gagal</p>
                    <p class="mt-0.5 text-danger-700 dark:text-danger-400">Percobaan {{ $export->created_at->diffForHumans() }} tidak berhasil.</p>
                @endif
            </div>

            <div class="shrink-0">
                @if ($isReady)
                    <x-filament::button
                        color="success"
                        icon="heroicon-o-arrow-down-tray"
                        size="sm"
                        tag="a"
                        :href="route('exports.download', $export)"
                        target="_blank"
                    >
                        Unduh PDF
                    </x-filament::button>
                @elseif ($isFailed && ! $this->isReadOnly)
                    <x-filament::button
                        color="danger"
                        icon="heroicon-o-arrow-path"
                        size="sm"
                        wire:click="openPublishModal"
                    >
                        Coba Lagi
                    </x-filament::button>
                @endif
            </div>
        </div>
    </div>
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
