<div class="flex flex-col h-screen bg-gray-100"
     @if($waitingForRender) wire:poll.1s="checkRenderStatus" @endif
     @pdf-ready.window="$refs.pdfFrame.src = $refs.pdfFrame.src.split('?')[0] + '?v=' + Date.now()">

    @if(session('signature_error'))
        <div class="mx-4 mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('signature_error') }}</div>
    @endif
    @if(session('signature_success'))
        <div class="mx-4 mt-3 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700" role="status">{{ session('signature_success') }}</div>
    @endif

    {{-- Header --}}
    <header class="shrink-0 bg-white border-b border-gray-200 px-4 py-3 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ $this->getBackUrl() }}"
               class="shrink-0 inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-800 transition-colors">
                <svg class="w-4 h-4" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/>
                </svg>
                <span class="hidden sm:inline">Kembali</span>
            </a>
            <div class="h-5 w-px bg-gray-200 shrink-0"></div>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">
                    {{ match($export->type) {
                        'laporan_unit_pdf'   => 'Laporan Unit · PDF',
                        'laporan_rs_pdf'     => 'Laporan RS · PDF',
                        'laporan_unit_excel' => 'Laporan Unit · Excel',
                        'laporan_rs_excel'   => 'Laporan RS · Excel',
                        'pdsa_pdf'           => 'PDSA · PDF',
                        default              => $export->type,
                    } }}
                </p>
                <p class="text-xs text-gray-400 truncate">{{ $export->getPeriodeLabel() }}</p>
            </div>
        </div>
        <span @class([
            'shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium',
            'bg-yellow-100 text-yellow-800' => $export->status === \App\Enums\ExportStatus::Ready,
            'bg-green-100 text-green-800'   => $export->status === \App\Enums\ExportStatus::Signed,
            'bg-blue-100 text-blue-800'     => $export->status === \App\Enums\ExportStatus::Rendering,
            'bg-gray-100 text-gray-600'     => ! in_array($export->status, [\App\Enums\ExportStatus::Ready, \App\Enums\ExportStatus::Signed, \App\Enums\ExportStatus::Rendering], true),
        ])>
            {{-- status di-cast ke ExportStatus; membandingkannya dengan string selalu gagal. --}}
            {{ match($export->status) {
                \App\Enums\ExportStatus::Ready     => 'Menunggu TTD',
                \App\Enums\ExportStatus::Signed    => 'Selesai',
                \App\Enums\ExportStatus::Rendering => 'Memproses...',
                default                            => $export->status->getLabel(),
            } }}
        </span>
    </header>

    {{-- Body --}}
    <div class="flex-1 flex flex-col md:flex-row overflow-hidden">

        {{-- PDF iframe --}}
        <div class="flex-1 min-h-0 relative">
            <iframe
                x-ref="pdfFrame"
                src="{{ route('exports.preview', $export) }}"
                class="w-full h-full border-0"
                title="Preview Dokumen"
            ></iframe>

            {{-- Selama PDF bertanda tangan dirender, PDF lama ditutup supaya tidak terbaca
                 seolah tanda tangan belum masuk. Hilang sendiri saat render selesai. --}}
            @if($waitingForRender)
                <div class="absolute inset-0 bg-gray-100 flex flex-col items-center justify-center gap-4 p-8" role="status" aria-live="polite">
                    <div class="w-full max-w-xl space-y-3 animate-pulse" aria-hidden="true">
                        <div class="h-5 w-2/3 rounded bg-gray-200"></div>
                        <div class="h-4 w-full rounded bg-gray-200"></div>
                        <div class="h-4 w-5/6 rounded bg-gray-200"></div>
                        <div class="h-40 w-full rounded bg-gray-200"></div>
                    </div>
                    <p class="text-sm text-gray-600">Tanda tangan tersimpan. Dokumen sedang disusun ulang, sebentar lagi tampil.</p>
                </div>
            @endif
        </div>

        {{-- TTD Panel --}}
        <aside class="shrink-0 w-full md:w-72 bg-white border-t md:border-t-0 md:border-l border-gray-200 flex flex-col overflow-y-auto">
            <div class="px-4 py-3 border-b border-gray-100">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Status Tanda Tangan</p>
            </div>

            @if($slotNotice)
                <div role="status" class="mx-4 mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                    {{ $slotNotice }}
                </div>
            @endif

            <div class="divide-y divide-gray-100">
                @forelse($export->signatures->sortBy('sort_order') as $sig)
                    <div class="px-4 py-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 mb-0.5">
                                    @if($sig->signed_at)
                                        <svg class="w-3.5 h-3.5 text-green-500 shrink-0" aria-hidden="true" focusable="false" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/>
                                        </svg>
                                    @else
                                        <svg class="w-3.5 h-3.5 text-gray-300 shrink-0" aria-hidden="true" focusable="false" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm0-2a6 6 0 100-12 6 6 0 000 12z" clip-rule="evenodd"/>
                                        </svg>
                                    @endif
                                    <p class="text-xs font-medium text-gray-700 truncate">{{ $sig->label_jabatan }}</p>
                                </div>
                                <p class="text-xs text-gray-500 truncate ml-5">{{ $sig->user?->name ?? '-' }}</p>
                                @if($sig->signed_at)
                                    <p class="text-xs text-green-600 ml-5 mt-0.5">{{ $sig->signed_at->translatedFormat('d M Y, H:i') }}</p>
                                @endif
                            </div>

                            {{-- TTD preview thumbnail --}}
                            @if($sig->signed_at && $sig->user?->signature_path)
                                <img src="{{ route('private.signature', $sig->user) }}"
                                     alt="Tanda tangan {{ $sig->user?->name }}"
                                     class="shrink-0 h-10 w-16 object-contain bg-gray-50 rounded border border-gray-100">
                            @endif
                        </div>

                        {{-- Tombol TTD --}}
                        @if(! $sig->signed_at && $sig->slot !== 'disusun_oleh')
                            @php
                                $user = auth()->user();
                                $canSign = $user->hasRole('admin') || $sig->user_id === $user->id;
                                $blockReason = $canSign ? $this->slotBlockReason($sig) : null;
                                $signable = $blockReason === null;
                            @endphp
                            @if($canSign)
                                <button
                                    wire:click="openModal({{ $sig->id }})"
                                    @disabled(! $signable)
                                    @if(! $signable) title="{{ $blockReason }}" @endif
                                    class="mt-2 w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ $signable ? 'bg-primary-600 hover:bg-primary-700 text-white' : 'bg-gray-100 text-gray-400 cursor-not-allowed' }}">
                                    <svg class="w-3.5 h-3.5" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                    </svg>
                                    Tanda Tangani
                                </button>
                                @if(! $signable)
                                    <p class="mt-1 text-xs text-gray-500">{{ $blockReason }}</p>
                                @endif
                            @endif
                        @endif

                        {{-- Tombol TTD untuk disusun_oleh (unit manager sign own slot) --}}
                        @if(! $sig->signed_at && $sig->slot === 'disusun_oleh' && $sig->user_id === auth()->id())
                            @php
                                $ownReason = $this->slotBlockReason($sig);
                            @endphp
                            <button
                                wire:click="openModal({{ $sig->id }})"
                                @disabled($ownReason !== null)
                                @if($ownReason) title="{{ $ownReason }}" @endif
                                class="mt-2 w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ $ownReason === null ? 'bg-primary-600 hover:bg-primary-700 text-white' : 'bg-gray-100 text-gray-400 cursor-not-allowed' }}">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                </svg>
                                Tanda Tangani
                            </button>
                            @if($ownReason)
                                <p class="mt-1 text-xs text-gray-500">{{ $ownReason }}</p>
                            @endif
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-6 text-center text-xs text-gray-400">Tidak ada slot TTD.</div>
                @endforelse
            </div>

            {{-- Download --}}
            <div class="mt-auto border-t border-gray-100 p-4">
                <a href="{{ route('exports.download', $export) }}"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-medium bg-gray-100 hover:bg-gray-200 text-gray-700 transition-colors">
                    <svg class="w-4 h-4" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                    </svg>
                    Unduh PDF
                </a>
            </div>
        </aside>
    </div>

    {{-- Modal TTD --}}
    @if($showModal && $this->signingSlot)
        @php
            $slot   = $this->signingSlot;
            $signer = $slot->user;
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
             wire:click.self="closeModal">
            <div class="w-full max-w-sm bg-white rounded-2xl shadow-2xl overflow-hidden" role="dialog" aria-modal="true" aria-labelledby="sign-modal-title">

                {{-- Modal header --}}
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <p id="sign-modal-title" class="text-sm font-semibold text-gray-800">Tanda Tangan Digital</p>
                    <button type="button" wire:click="closeModal" aria-label="Tutup modal tanda tangan" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-5 h-5" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                {{-- Dokumen + signer info --}}
                <div class="px-5 py-4 border-b border-gray-100">
                    <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Dokumen</p>
                    <p class="text-sm font-medium text-gray-800">
                        {{ match($export->type) {
                            'laporan_unit_pdf' => 'Laporan Unit · PDF',
                            'laporan_rs_pdf'   => 'Laporan RS · PDF',
                            'pdsa_pdf'         => 'PDSA · PDF',
                            default            => $export->type,
                        } }}
                    </p>
                    <p class="text-xs text-gray-500">{{ $export->getPeriodeLabel() }}</p>
                </div>

                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-4">
                    <div>
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Penanda Tangan</p>
                        <p class="text-sm font-medium text-gray-800">{{ $signer?->name ?? '-' }}</p>
                        <p class="text-xs text-gray-500">{{ $slot->label_jabatan }}</p>
                    </div>
                    <div class="shrink-0 bg-gray-50 rounded-xl border border-gray-200 p-2 min-w-[72px] min-h-[48px] flex items-center justify-center">
                        @if($signer?->signature_path)
                            <img src="{{ route('private.signature', $signer) }}" alt="Tanda tangan {{ $signer?->name }}" class="max-h-12 max-w-[72px] object-contain">
                        @else
                            <span class="text-xs text-gray-400">Belum ada TTD</span>
                        @endif
                    </div>
                </div>

                {{-- Persetujuan + konfirmasi identitas --}}
                <div class="px-5 py-4">
                    <p class="text-xs text-gray-500 mb-4 leading-relaxed">
                        Dengan menandatangani, Anda menyetujui dan bertanggung jawab atas isi dokumen ini.
                    </p>

                    @if(auth()->user()?->sdm_user_id)
                        <p class="text-xs text-gray-600">Akun ini menggunakan SSO karyawan. Password akan diminta langsung oleh Portal Karyawan.</p>
                    @else
                    <label for="sign-password" class="block text-xs font-medium text-gray-700 mb-1.5">
                        Konfirmasi Password SIMUTU
                    </label>
                    <div class="relative" x-data="{ show: false }">
                        <input
                            id="sign-password"
                            wire:model="password"
                            wire:keydown.enter="confirmSign"
                            :type="show ? 'text' : 'password'"
                            class="w-full rounded-lg border border-gray-300 bg-white text-sm text-gray-800 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            @if($errorMsg) aria-invalid="true" aria-describedby="sign-password-error" @endif
                        >
                        <button
                            x-on:click="show = !show"
                            type="button"
                            x-bind:aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                            <svg x-show="!show" class="w-4 h-4" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <svg x-show="show" class="w-4 h-4" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="display:none">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                            </svg>
                        </button>
                    </div>
                    @endif

                    @if($errorMsg)
                        <p id="sign-password-error" role="alert" class="mt-2 text-xs text-red-600">{{ $errorMsg }}</p>
                    @endif
                </div>

                {{-- Actions --}}
                <div class="px-5 pb-5 flex gap-3">
                    <button
                        type="button"
                        wire:click="closeModal"
                        class="flex-1 px-4 py-2 rounded-lg text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                        Batal
                    </button>
                    @if(auth()->user()?->sdm_user_id)
                    <button type="button" wire:click="beginSdmReauthentication" wire:loading.attr="disabled" wire:target="beginSdmReauthentication" class="flex-1 px-4 py-2 rounded-lg text-sm font-medium bg-primary-600 hover:bg-primary-700 disabled:opacity-50 text-white transition-colors">
                        <span wire:loading.remove wire:target="beginSdmReauthentication">Konfirmasi di SDM</span>
                        <span wire:loading wire:target="beginSdmReauthentication">Membuka portal...</span>
                    </button>
                    @else
                    <button
                        type="button"
                        wire:click="confirmSign"
                        wire:loading.attr="disabled"
                        wire:target="confirmSign"
                        class="flex-1 px-4 py-2 rounded-lg text-sm font-medium bg-primary-600 hover:bg-primary-700 disabled:opacity-50 text-white transition-colors inline-flex items-center justify-center gap-2">
                        <svg wire:loading wire:target="confirmSign" class="w-4 h-4 animate-spin" aria-hidden="true" focusable="false" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 12 0 12 12h-4z"></path>
                        </svg>
                        <span wire:loading.remove wire:target="confirmSign">Tanda Tangani</span>
                        <span wire:loading wire:target="confirmSign">Memproses...</span>
                    </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

</div>
