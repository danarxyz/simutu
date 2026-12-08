<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100">
                Kamus Unit Tahun {{ $this->book->year }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Pilih unit kerja, tinjau isi otomatis, lalu terbitkan Kamus Mutu Unit.
            </p>
        </div>

        @unless ($this->isReadOnly)
            <div class="flex shrink-0 flex-col items-end gap-2">
                <div class="flex gap-2">
                    @if ($this->isReadyToPublish)
                        <x-filament::button color="gray" wire:click="previewGabungan" wire:loading.attr="disabled" wire:target="previewGabungan">
                            <span wire:loading.remove wire:target="previewGabungan">Preview PDF Final</span>
                            <span wire:loading wire:target="previewGabungan">Sedang membuat preview...</span>
                        </x-filament::button>
                    @endif
                    <x-filament::button
                        color="primary"
                        wire:click="terbitkan"
                        wire:confirm="Terbitkan Kamus Unit '{{ $this->selectedUnit?->name }}' Tahun {{ $this->book->year }}? PDF akan dibuat di Riwayat Ekspor."
                        :disabled="! $this->isReadyToPublish || $this->hasProcessingExport"
                        :title="$this->hasProcessingExport ? 'Penerbitan kamus untuk buku ini sedang berjalan. Tunggu sampai selesai.' : (! $this->isReadyToPublish ? 'Upload Cover PDF terlebih dahulu' : '')"
                    >
                        {{ $this->hasProcessingExport ? 'Sedang diproses...' : 'Terbitkan PDF Final' }}
                    </x-filament::button>
                </div>
                @if ($previewUrl)
                    <div class="flex items-center gap-2 rounded-lg border border-success-200 bg-success-50 px-3 py-2 text-sm">
                        <x-filament::icon icon="heroicon-o-document-check" class="h-4 w-4 text-success-600" />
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
                    Buku ini telah diarsipkan. Kamus Unit hanya dapat dilihat.
                @else
                    Anda memiliki akses baca. Penerbitan Kamus Unit hanya dapat dilakukan oleh admin.
                @endif
            </p>
        </div>
    @endif

    <x-filament::section heading="Unit Kerja">
        <x-slot name="description">
            Kamus Unit memuat indikator yang dipetakan aktif ke unit terpilih.
        </x-slot>

        <div class="max-w-md">
            <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-200" for="kamus-unit-selector">
                Unit kerja
            </label>
            <select
                id="kamus-unit-selector"
                wire:change="selectUnit($event.target.value)"
                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
            >
                <option value="">Pilih Unit</option>
                @foreach($this->availableUnits as $unit)
                    <option value="{{ $unit->id }}" {{ $selectedUnitId == $unit->id ? 'selected' : '' }}>
                        {{ $unit->name }}
                    </option>
                @endforeach
            </select>
        </div>
    </x-filament::section>

    @if (! $selectedUnitId)
        <x-filament::section>
            <div class="flex items-center gap-3 text-sm text-gray-500 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-building-office" class="h-5 w-5" />
                <span>Pilih unit kerja untuk melihat isi Kamus Unit.</span>
            </div>
        </x-filament::section>
    @else
        @if ($this->isReadyToPublish)
            <div class="flex items-center gap-3 rounded-xl border border-success-200 bg-success-50 px-4 py-3 dark:border-success-800 dark:bg-success-950/20">
                <x-filament::icon icon="heroicon-s-check-circle" class="h-5 w-5 shrink-0 text-success-600 dark:text-success-400" />
                <p class="text-sm font-medium text-success-800 dark:text-success-300">
                    Cover tersedia. Kamus Unit {{ $this->selectedUnit?->name }} siap diterbitkan.
                </p>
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
                                wire:click="terbitkan"
                                wire:confirm="Coba terbitkan ulang Kamus Unit '{{ $this->selectedUnit?->name }}'?"
                            >
                                Coba Lagi
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <x-filament::section heading="Urutan PDF Final">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Cover berasal dari file yang diunggah. Daftar isi dan profil indikator dibuat otomatis dari data pemetaan unit.
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                @foreach (['Cover', 'Daftar Isi', 'INM', 'IMP-RS', 'IMP-Unit', 'Indikator Unit'] as $i => $label)
                    @if ($i > 0)
                        <span class="text-gray-400">lalu</span>
                    @endif
                    <span class="rounded-md bg-gray-100 px-2 py-0.5 font-medium dark:bg-gray-800">{{ $label }}</span>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Dokumen dari Upload">
            <x-slot name="description">File berikut akan digabung apa adanya ke PDF final.</x-slot>
            <div class="divide-y divide-gray-100 dark:divide-gray-800">
                @php
                    $type = 'cover';
                    $tmpProp = 'tmpCover';
                    $label = 'Cover';
                    $desc = 'Halaman pertama PDF final.';
                @endphp
                @include('livewire.kamus-rs.partials.upload-slot', compact('type', 'tmpProp', 'label', 'desc'))
            </div>
        </x-filament::section>

        @if($this->unitData)
            <x-filament::section heading="Isi Otomatis">
                <x-slot name="description">
                    Ringkasan indikator yang akan masuk ke Kamus Unit {{ $this->selectedUnit?->name }}.
                </x-slot>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                    @php
                        // Bab kosong disembunyikan dan hurufnya diberikan berurutan hanya
                        // untuk bab yang berisi, mengikuti PDF kamus unit: tidak semua unit
                        // punya indikator INM atau IMP-RS.
                        $babUnit = collect([
                            ['Indikator Mutu Nasional', 'INM', $this->unitData['inm']],
                            ['Indikator Mutu Prioritas RS', 'IMP-RS', $this->unitData['imp_rs']],
                            ['Indikator Mutu Prioritas Unit', 'IMP-Unit', $this->unitData['imp_unit']],
                            ['Indikator Mutu Unit', 'Indikator Unit', $this->unitData['unit_indicators']],
                        ])->filter(fn (array $bab) => $bab[2]->isNotEmpty())->values();
                    @endphp
                    @forelse($babUnit as [$title, $shortTitle, $indicators])
                        @php $letter = chr(ord('A') + $loop->index); @endphp
                        <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">{{ $letter }}. {{ $shortTitle }}</p>
                                    <h3 class="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $title }}</h3>
                                </div>
                                <span class="rounded-md bg-primary-50 px-2 py-1 text-xs font-semibold text-primary-700 dark:bg-primary-900/20 dark:text-primary-300">
                                    {{ $indicators->count() }}
                                </span>
                            </div>
                            <div class="mt-3 space-y-1.5">
                                @forelse($indicators->take(4) as $i => $indicator)
                                    <p class="line-clamp-2 text-sm text-gray-600 dark:text-gray-300">{{ $i + 1 }}. {{ $indicator->judul_indikator }}</p>
                                @empty
                                    <p class="text-sm text-gray-400">Belum ada indikator.</p>
                                @endforelse
                                @if($indicators->count() > 4)
                                    <p class="text-xs font-medium text-gray-400">+{{ $indicators->count() - 4 }} indikator lainnya</p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="col-span-full text-sm text-gray-500 dark:text-gray-400">
                            Belum ada indikator yang dipetakan ke unit ini.
                        </p>
                    @endforelse
                </div>
            </x-filament::section>
        @endif
    @endif

    @if ($replacingType)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="cancelReplace">
            <div class="mx-4 w-full max-w-md rounded-xl bg-white p-6 shadow-xl dark:bg-gray-900">
                <h3 class="mb-4 text-base font-semibold text-gray-900 dark:text-gray-100">
                    Ganti Cover?
                </h3>
                <div class="space-y-2 text-sm text-gray-700 dark:text-gray-300">
                    <p>File saat ini: <span class="font-medium">{{ $this->documents['cover']?->original_name }}</span></p>
                    <p>File baru: <span class="font-medium">{{ $pendingReplaceName }}</span></p>
                    <p class="mt-2 text-xs text-gray-500">PDF final berikutnya akan menggunakan file baru ini. File lama tetap tersimpan di riwayat.</p>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button wire:click="cancelReplace" class="px-4 py-2 text-sm text-gray-600 transition hover:text-gray-800">
                        Batal
                    </button>
                    <button wire:click="confirmReplace" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-primary-700">
                        Ganti File
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
