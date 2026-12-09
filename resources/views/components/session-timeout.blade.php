@auth
@php
    $idleLimitSeconds = (config('session.lifetime') - 5) * 60;
    $warningSeconds   = 5 * 60;
    $logoutUrl        = filament()->getCurrentPanel()?->getLogoutUrl() ?? url('/admin/logout');
@endphp

<div
    x-data="{
        idleLimit: {{ $idleLimitSeconds }},
        warningDuration: {{ $warningSeconds }},
        idle: 0,
        countdown: {{ $warningSeconds }},
        showWarning: false,
        showExpired: false,

        init() {
            const reset = () => {
                if (this.showExpired) return;
                this.idle = 0;
                if (this.showWarning) {
                    this.showWarning = false;
                    this.countdown = this.warningDuration;
                }
            };
            ['mousemove','keydown','click','scroll','touchstart'].forEach(e => {
                document.addEventListener(e, reset, { passive: true });
            });
            document.addEventListener('livewire:request', reset);
            window.addEventListener('livewire-session-expired', () => {
                this.showWarning = false;
                this.showExpired = true;
            });
            setInterval(() => {
                if (this.showExpired) return;
                if (this.showWarning) {
                    this.countdown--;
                    if (this.countdown <= 0) { this.showWarning = false; this.showExpired = true; }
                } else {
                    this.idle++;
                    if (this.idle >= this.idleLimit) { this.showWarning = true; this.countdown = this.warningDuration; }
                }
            }, 1000);
        },

        async ping() {
            try {
                await fetch('{{ url('/ping-session') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            } catch (e) {}
            this.idle = 0;
            this.countdown = this.warningDuration;
            this.showWarning = false;
        },

        // force: sesi sudah habis, jadi tidak perlu bertanya soal isian belum disimpan (lihat loading.js).
        logout(force = false) {
            const f = document.createElement('form');
            if (force) f.dataset.simutuForceLogout = '1';
            f.method = 'POST';
            f.action = '{{ $logoutUrl }}';
            const t = document.createElement('input');
            t.type = 'hidden'; t.name = '_token'; t.value = '{{ csrf_token() }}';
            f.appendChild(t); document.body.appendChild(f); f.requestSubmit();
        },

        get ringOffset() { return 188.5 * (1 - this.countdown / this.warningDuration); },
        get isUrgent() { return this.countdown <= 60; },
        get countdownLabel() {
            const m = Math.floor(this.countdown / 60), s = this.countdown % 60;
            return m + ':' + String(s).padStart(2, '0');
        },
        get countdownLabelFull() {
            const m = Math.floor(this.countdown / 60), s = this.countdown % 60;
            return m + ' menit ' + s + ' detik';
        }
    }"
>
    {{-- Warning modal --}}
    <div
        x-show="showWarning" x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[9999] flex items-center justify-center"
        style="background:rgba(0,0,0,0.5);backdrop-filter:blur(2px);"
    >
        <div class="bg-white rounded-2xl border border-gray-100 shadow-2xl p-6 w-80 max-w-[90vw]">

            <div class="w-11 h-11 rounded-xl bg-amber-50 flex items-center justify-center mx-auto mb-4">
                <x-heroicon-s-clock class="w-6 h-6 text-amber-600" />
            </div>

            <p class="text-[15px] font-semibold text-gray-900 text-center mb-1">Sesi akan berakhir</p>
            <p class="text-sm text-gray-500 text-center mb-5 leading-relaxed">Anda tidak aktif. Sesi akan ditutup otomatis dalam:</p>

            {{-- Ring countdown --}}
            <div class="mx-auto mb-5 text-center">
                <div class="relative w-[72px] h-[72px] mx-auto">
                    <svg viewBox="0 0 72 72" width="72" height="72" class="absolute inset-0 -rotate-90">
                        <circle cx="36" cy="36" r="30" fill="none" stroke="#FAEEDA" stroke-width="5"/>
                        <circle
                            cx="36" cy="36" r="30" fill="none" stroke-width="5" stroke-linecap="round"
                            stroke-dasharray="188.5"
                            :stroke-dashoffset="ringOffset"
                            :stroke="isUrgent ? '#E24B4A' : '#BA7517'"
                        />
                    </svg>
                    <div
                        class="absolute inset-0 flex items-center justify-center text-xl font-medium"
                        :class="isUrgent ? 'text-red-500' : 'text-amber-600'"
                        x-text="countdownLabel"
                    ></div>
                </div>
                <p class="text-xs text-gray-500 mt-1.5" x-text="countdownLabelFull"></p>
            </div>

            {{-- Save notice --}}
            <div class="bg-amber-50 border border-amber-200 rounded-xl px-3 py-2.5 flex items-start gap-2 mb-4">
                <x-heroicon-s-exclamation-triangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                <p class="text-xs text-amber-800 leading-relaxed">Simpan pekerjaan Anda sekarang. Data yang belum tersimpan akan hilang jika sesi berakhir.</p>
            </div>

            <button
                @click="ping()"
                x-init="$watch('showWarning', v => { if (v) $nextTick(() => $el.focus()) })"
                class="flex items-center justify-center w-full gap-2 rounded-xl bg-amber-600 hover:bg-amber-500 px-4 py-4 text-base font-bold text-white transition-colors shadow-lg ring-2 ring-amber-300 mb-3 focus:outline-none focus:ring-4 focus:ring-amber-400"
            >
                <x-heroicon-s-arrow-path class="w-5 h-5" />
                Lanjut Bekerja
            </button>

            <button
                @click="logout()"
                class="flex items-center justify-center w-full gap-2 rounded-xl border border-gray-200 px-4 py-2.5 text-xs font-medium text-gray-500 hover:bg-gray-50 transition-colors"
            >
                <x-heroicon-s-arrow-left-on-rectangle class="w-3.5 h-3.5" />
                Logout
            </button>
        </div>
    </div>

    {{-- Expired modal --}}
    <div
        x-show="showExpired" x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[9999] flex items-center justify-center"
        style="background:rgba(0,0,0,0.65);backdrop-filter:blur(3px);"
    >
        <div class="bg-white rounded-2xl border border-gray-100 shadow-2xl p-6 w-80 max-w-[90vw]">

            <div class="w-11 h-11 rounded-xl bg-red-50 flex items-center justify-center mx-auto mb-4">
                <x-heroicon-s-lock-closed class="w-6 h-6 text-red-500" />
            </div>

            <p class="text-[15px] font-semibold text-gray-900 text-center mb-2">Sesi telah berakhir</p>
            <p class="text-sm text-gray-500 text-center mb-5 leading-relaxed">Demi keamanan, sesi Anda telah ditutup otomatis setelah tidak aktif.</p>

            <button
                @click="logout(true)"
                class="flex items-center justify-center w-full gap-2 rounded-xl bg-red-500 hover:bg-red-600 px-4 py-3 text-sm font-semibold text-white transition-colors"
            >
                <x-heroicon-s-arrow-right-on-rectangle class="w-4 h-4" />
                Masuk kembali
            </button>
        </div>
    </div>
</div>
@endauth
