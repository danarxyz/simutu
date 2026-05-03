<x-filament-panels::page>
    <div wire:poll.10s>
    @if($this->pendingExports->isEmpty())
        <p class="text-gray-500 dark:text-gray-400 text-sm">Tidak ada dokumen yang menunggu TTD kedua.</p>
    @else
        <div class="space-y-4">
            @foreach($this->pendingExports as $export)
                <div class="bg-white dark:bg-gray-900 rounded-xl border dark:border-white/10 p-4 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="font-medium text-sm text-gray-900 dark:text-white truncate">
                            {{ $export->user->name }} — {{ $export->type }}
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            TTD pertama: {{ $export->firstSigner?->name ?? '—' }}
                            ({{ $export->first_signed_at?->translatedFormat('d F Y H:i') }})
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            Dibuat: {{ $export->created_at->translatedFormat('d F Y H:i') }}
                        </p>
                    </div>
                    <div class="flex gap-2 shrink-0">
                        {{ ($this->signSecondAction)(['record' => $export]) }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    </div>
</x-filament-panels::page>
