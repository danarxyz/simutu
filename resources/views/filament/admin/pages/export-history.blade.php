<x-filament-panels::page>
    <div wire:poll.5s class="space-y-4">
        @forelse($this->exports as $export)
            <div class="bg-white dark:bg-gray-900 rounded-xl border dark:border-white/10 p-4 flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <p class="font-medium text-sm text-gray-900 dark:text-white truncate">
                        {{ $export->type }} — {{ $export->user->name }}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        {{ $export->created_at->translatedFormat('d F Y H:i') }}
                    </p>
                    @if($export->first_signed_at)
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            TTD 1: {{ $export->firstSigner?->name ?? '—' }}
                            ({{ $export->first_signed_at->translatedFormat('d F Y H:i') }})
                        </p>
                    @endif
                    @if($export->second_signed_at)
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            TTD 2: {{ $export->secondSigner?->name ?? '—' }}
                            ({{ $export->second_signed_at->translatedFormat('d F Y H:i') }})
                        </p>
                    @endif
                    <span class="mt-1 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium
                        @if($export->status === 'ready') bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200
                        @elseif($export->status === 'processing') bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200
                        @elseif($export->status === 'pending_second_signature') bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200
                        @elseif($export->status === 'signed') bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-200
                        @elseif($export->status === 'failed') bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200
                        @else bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200
                        @endif">
                        {{ match($export->status) {
                            'processing' => 'Diproses',
                            'ready' => 'Siap Unduh',
                            'pending_second_signature' => 'Menunggu TTD Kedua',
                            'signed' => 'Sudah Ditandatangani',
                            'failed' => 'Gagal',
                            'expired' => 'Kadaluarsa',
                            default => $export->status,
                        } }}
                    </span>
                </div>
                <div class="flex gap-2 shrink-0">
                    @if(in_array($export->status, ['ready', 'pending_second_signature', 'signed']))
                        {{ ($this->previewAction)(['record' => $export]) }}
                        {{ ($this->downloadAction)(['record' => $export]) }}
                    @endif
                    @if($export->status === 'ready')
                        {{ ($this->signFirstAction)(['record' => $export]) }}
                    @endif
                    @if(in_array($export->status, ['failed', 'expired']))
                        {{ ($this->exportUlangAction)(['record' => $export]) }}
                    @endif
                    @if($export->status === 'processing')
                        <span class="text-xs text-gray-400 dark:text-gray-500 animate-pulse self-center">Sedang diproses...</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-gray-500 dark:text-gray-400 text-sm">Belum ada export.</p>
        @endforelse
    </div>
</x-filament-panels::page>
