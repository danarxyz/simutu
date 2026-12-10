<x-filament-panels::page>
    <div wire:poll.10s>
    @php
        $grouped         = $this->pendingSlots->groupBy('export_id');
        $outboundGrouped = $this->outboundSlots->groupBy('export_id');
        $inboundCount    = $this->pendingSlots->count();
        $outboundCount   = $this->outboundSlots->count();
        $typeLabel = fn(string $t) => match($t) {
            'laporan_unit_pdf'   => 'Laporan Unit · PDF',
            'laporan_unit_excel' => 'Laporan Unit · Excel',
            'laporan_rs_pdf'     => 'Laporan RS · PDF',
            'laporan_rs_excel'   => 'Laporan RS · Excel',
            'pdsa_pdf'           => 'PDSA · PDF',
            default              => $t,
        };
        $waUrl = fn($phone, $name, $export) => 'https://wa.me/' . preg_replace('/\D/', '', $phone)
            . '?text=' . rawurlencode(
                "Yth. {$name},\n\nMohon tanda tangan dokumen *{$typeLabel($export->type)}* — {$export->getPeriodeLabel()} di SIMUTU.\n\n"
                . config('app.url') . '/admin/antrian-ttd'
            );
    @endphp

    {{-- Tabs --}}
    <div class="flex gap-1 border-b border-gray-200 dark:border-white/10 mb-4">
        <button wire:click="$set('activeTab', 'inbound')"
                class="px-4 py-2 text-sm font-medium transition-colors rounded-t-lg
                    {{ $activeTab === 'inbound'
                        ? 'text-primary-600 dark:text-primary-400 border-b-2 border-primary-600 dark:border-primary-400'
                        : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200' }}">
            Masuk
            @if($inboundCount > 0)
                <span class="ml-1.5 inline-flex items-center justify-center w-5 h-5 rounded-full text-xs
                    {{ $activeTab === 'inbound' ? 'bg-primary-100 dark:bg-primary-900 text-primary-600 dark:text-primary-400' : 'bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-400' }}">
                    {{ $inboundCount }}
                </span>
            @endif
        </button>
        <button wire:click="$set('activeTab', 'outbound')"
                class="px-4 py-2 text-sm font-medium transition-colors rounded-t-lg
                    {{ $activeTab === 'outbound'
                        ? 'text-primary-600 dark:text-primary-400 border-b-2 border-primary-600 dark:border-primary-400'
                        : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200' }}">
            Keluar
            @if($outboundCount > 0)
                <span class="ml-1.5 inline-flex items-center justify-center w-5 h-5 rounded-full text-xs
                    {{ $activeTab === 'outbound' ? 'bg-primary-100 dark:bg-primary-900 text-primary-600 dark:text-primary-400' : 'bg-gray-100 dark:bg-white/10 text-gray-500 dark:text-gray-400' }}">
                    {{ $outboundCount }}
                </span>
            @endif
        </button>
    </div>

    {{-- INBOUND --}}
    @if($activeTab === 'inbound')
        @if($grouped->isEmpty())
            <x-filament::section>
                <div class="flex items-center gap-3 py-2 text-sm text-gray-500 dark:text-gray-400">
                    <x-heroicon-o-check-circle class="w-5 h-5 text-success-500 shrink-0" />
                    Tidak ada dokumen yang menunggu tanda tangan Anda.
                </div>
            </x-filament::section>
        @else
            <div class="space-y-4">
                @foreach($grouped as $exportId => $slots)
                    @php $export = $slots->first()->export; @endphp
                    <x-filament::section>
                        <div class="flex items-start justify-between gap-4 mb-4">
                            <div>
                                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $typeLabel($export->type) }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $export->getPeriodeLabel() }}</p>
                                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $export->created_at->translatedFormat('d M Y, H:i') }}</p>
                                @php
                                    $allSigs  = $export->signatures->sortBy('sort_order')->values();
                                    $doneSigs = $allSigs->whereNotNull('signed_at')->count();
                                @endphp
                                @if($allSigs->count() > 0)
                                    <div class="mt-2 flex items-center gap-2">
                                        <div class="flex w-40 gap-1" role="img" aria-label="{{ $doneSigs }} dari {{ $allSigs->count() }} tanda tangan selesai">
                                            @foreach($allSigs as $progressSig)
                                                <span class="h-1.5 flex-1 rounded-full {{ $progressSig->signed_at ? 'bg-primary-500' : 'bg-gray-200 dark:bg-white/10' }}"></span>
                                            @endforeach
                                        </div>
                                        <span class="text-xs tabular-nums text-gray-500 dark:text-gray-400">{{ $doneSigs }} dari {{ $allSigs->count() }} selesai</span>
                                    </div>
                                @endif
                            </div>
                            <a href="{{ route('exports.preview', $export) }}" target="_blank"
                               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-300 dark:border-white/20 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-white/5 transition-colors">
                                <x-heroicon-o-eye class="w-3.5 h-3.5" />Preview
                            </a>
                        </div>
                        <div class="divide-y divide-gray-100 dark:divide-white/10 border border-gray-100 dark:border-white/10 rounded-lg overflow-hidden">
                            @foreach($slots->sortBy('sort_order') as $sig)
                                <div class="flex items-center justify-between gap-4 px-4 py-3 bg-gray-50 dark:bg-white/5">
                                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $sig->label_jabatan }}</p>
                                    <div class="shrink-0">{{ ($this->signAction)(['signatureId' => $sig->id]) }}</div>
                                </div>
                            @endforeach
                        </div>
                    </x-filament::section>
                @endforeach
            </div>
        @endif
    @endif

    {{-- OUTBOUND --}}
    @if($activeTab === 'outbound')
        @if($outboundGrouped->isEmpty())
            <x-filament::section>
                <div class="flex items-center gap-3 py-2 text-sm text-gray-500 dark:text-gray-400">
                    <x-heroicon-o-check-circle class="w-5 h-5 text-success-500 shrink-0" />
                    Semua dokumen Anda sudah lengkap tanda tangannya.
                </div>
            </x-filament::section>
        @else
            <div class="space-y-4">
                @foreach($outboundGrouped as $exportId => $slots)
                    @php $export = $slots->first()->export; @endphp
                    <x-filament::section>
                        <div class="flex items-start justify-between gap-4 mb-4">
                            <div>
                                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $typeLabel($export->type) }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $export->getPeriodeLabel() }}</p>
                                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $export->created_at->translatedFormat('d M Y, H:i') }}</p>
                                @php
                                    $allSigs  = $export->signatures->sortBy('sort_order')->values();
                                    $doneSigs = $allSigs->whereNotNull('signed_at')->count();
                                @endphp
                                @if($allSigs->count() > 0)
                                    <div class="mt-2 flex items-center gap-2">
                                        <div class="flex w-40 gap-1" role="img" aria-label="{{ $doneSigs }} dari {{ $allSigs->count() }} tanda tangan selesai">
                                            @foreach($allSigs as $progressSig)
                                                <span class="h-1.5 flex-1 rounded-full {{ $progressSig->signed_at ? 'bg-primary-500' : 'bg-gray-200 dark:bg-white/10' }}"></span>
                                            @endforeach
                                        </div>
                                        <span class="text-xs tabular-nums text-gray-500 dark:text-gray-400">{{ $doneSigs }} dari {{ $allSigs->count() }} selesai</span>
                                    </div>
                                @endif
                            </div>
                            <a href="{{ route('exports.preview', $export) }}" target="_blank"
                               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-300 dark:border-white/20 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-white/5 transition-colors">
                                <x-heroicon-o-eye class="w-3.5 h-3.5" />Preview
                            </a>
                        </div>
                        <div class="divide-y divide-gray-100 dark:divide-white/10 border border-gray-100 dark:border-white/10 rounded-lg overflow-hidden">
                            @foreach($slots->sortBy('sort_order') as $sig)
                                <div class="flex items-center justify-between gap-4 px-4 py-3 bg-gray-50 dark:bg-white/5">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $sig->label_jabatan }}</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $sig->user?->name ?? '-' }}</p>
                                    </div>
                                    @if($sig->user?->phone_number)
                                        <a href="{{ $waUrl($sig->user->phone_number, $sig->user->name, $export) }}"
                                           target="_blank"
                                           class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-[#25D366] text-white hover:bg-[#1ebe5d] transition-colors">
                                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                            WhatsApp
                                        </a>
                                    @else
                                        <span class="text-xs text-gray-400 dark:text-gray-500 italic">No. WA tidak ada</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </x-filament::section>
                @endforeach
            </div>
        @endif
    @endif
    </div>
</x-filament-panels::page>
