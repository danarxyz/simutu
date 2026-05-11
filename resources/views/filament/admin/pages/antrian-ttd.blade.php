<x-filament-panels::page>
    <div wire:poll.10s>
    @if($this->pendingSlots->isEmpty())
        <p class="text-gray-500 dark:text-gray-400 text-sm">Tidak ada slot TTD yang menunggu tanda tangan.</p>
    @else
        <div class="space-y-3">
            @foreach($this->pendingSlots as $sig)
                <div class="bg-white dark:bg-gray-900 rounded-xl border dark:border-white/10 p-4 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="font-medium text-sm text-gray-900 dark:text-white">
                            {{ $sig->export->user->name }} —
                            {{ match($sig->export->type) {
                                'laporan_unit_pdf'   => 'Laporan Unit PDF',
                                'laporan_unit_excel' => 'Laporan Unit Excel',
                                'laporan_rs_pdf'     => 'Laporan RS PDF',
                                'laporan_rs_excel'   => 'Laporan RS Excel',
                                'pdsa_pdf'           => 'PDSA PDF',
                                default              => $sig->export->type,
                            } }}
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            Slot: <span class="font-semibold">{{ $sig->label_jabatan }}</span>
                            · Penanda tangan: {{ $sig->user?->name ?? '—' }}
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            Dibuat: {{ $sig->export->created_at->translatedFormat('d F Y H:i') }}
                        </p>
                    </div>
                    <div class="flex gap-2 shrink-0">
                        <a href="{{ route('exports.preview', $sig->export) }}" target="_blank"
                           class="text-xs text-primary-600 hover:underline">Preview</a>
                        {{ ($this->signAction)(['signatureId' => $sig->id]) }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    </div>
</x-filament-panels::page>
