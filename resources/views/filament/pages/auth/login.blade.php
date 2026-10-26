<div class="min-h-screen flex items-center justify-center relative overflow-hidden bg-gray-950">
    <script>
        document.title = 'Login — SIMUTU';
    </script>
    {{-- BACKGROUND IMAGE WITH OVERLAY --}}
    <div class="absolute inset-0 z-0 bg-gray-900">
        <img src="{{ asset('images/login-bg.webp') }}" alt="" aria-hidden="true" fetchpriority="high" decoding="async" width="900" height="600" class="absolute inset-0 h-full w-full object-cover">
        <div class="absolute inset-0 bg-gray-950/45"></div>
        <div class="absolute inset-0 bg-gradient-to-br from-gray-950/50 via-transparent to-amber-950/45"></div>
    </div>

    {{-- LOGIN CARD --}}
    <div class="relative z-10 w-full max-w-md px-6">
        <div class="bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-white/20 p-8 lg:p-10">
            {{-- BRANDING --}}
            <div class="mb-8 flex flex-col items-center text-center">
                {{-- h-20 bukan h-16: tinggi yang sama dengan logo RS sebelumnya, dan
                     kelasnya sudah ada di theme CSS hasil build. h-16 belum pernah
                     dipakai di panel mana pun, jadi tanpa build ulang Tailwind tidak
                     memancarkan aturannya dan SVG ini melar selebar kartu. --}}
                <x-simutu-mark class="h-20 w-auto" />
                <p class="mt-3 text-3xl font-black leading-none tracking-tight text-gray-900">
                    SI<span class="text-amber-600">MUTU</span>
                </p>
                <p class="mt-1 text-sm leading-snug text-balance text-gray-600">
                    {{ $this->getSubHeading() }}
                </p>
            </div>

            {{--
                SSO KARYAWAN

                Halaman ini hampir tidak pernah terlihat saat SSO aktif:
                Login::mount() memantulkan pegawai langsung ke SDM. Yang
                mendarat di sini hanya dua keadaan, dan keduanya butuh tombol
                ini: alur SSO yang baru gagal (harus bisa dicoba lagi) dan
                kunjungan dengan ?lokal=1.
            --}}
            @if (app(\App\Services\SdmDirectory::class)->isEnabled())
                <div class="mb-6">
                    <a href="{{ route('sdm.redirect') }}"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-amber-600 py-3 text-sm font-bold text-white transition hover:bg-amber-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600">
                        <x-filament::icon icon="heroicon-m-identification" class="h-5 w-5" />
                        Masuk dengan akun karyawan
                    </a>
                    <p class="mt-2 text-center text-xs text-gray-500">
                        Pakai username dan password Sistem SDM. SIMUTU tidak punya password sendiri.
                    </p>
                </div>
            @endif

            {{--
                Form username + password adalah jalur cadangan, bukan pilihan
                sederajat: hampir semua pengguna masuk lewat SDM. Dinamai apa
                adanya supaya pegawai tidak mencoba memasukkan password SDM-nya
                ke sini lalu menyimpulkan passwordnya salah.
            --}}
            @if (app(\App\Services\SdmDirectory::class)->isEnabled())
                <div class="mb-6 flex items-center gap-3">
                    <span class="h-px flex-1 bg-gray-200"></span>
                    <span class="text-xs font-semibold text-gray-500">akun non-pegawai</span>
                    <span class="h-px flex-1 bg-gray-200"></span>
                </div>
            @endif

            {{-- FORM --}}
            <form wire:submit="authenticate" novalidate class="space-y-6"
                x-data="{
                    username: $wire.entangle('data.username'),
                    password: $wire.entangle('data.password'),
                    get canSubmit() { return this.username?.trim().length > 0 && this.password?.trim().length > 0 }
                }"
            >
                {{ $this->form }}

                @error('auth')
                    <p class="text-center text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="pt-2">
                    <x-filament::button
                        type="submit"
                        color="amber"
                        size="xl"
                        x-bind:disabled="!canSubmit"
                        x-bind:class="{ 'opacity-50 cursor-not-allowed': !canSubmit }"
                        class="w-full py-3 bg-amber-600 hover:bg-amber-500 shadow-md font-bold text-white transition-all"
                    >
                        Masuk
                    </x-filament::button>
                </div>

                @php $adminWa = \App\Models\Setting::get(\App\Enums\SettingKey::AdminWaNumber); @endphp
                <div class="text-center" x-data="{ open: false }">
                    <button type="button" @click="open = !open"
                        class="text-sm text-gray-600 hover:text-amber-600 transition-colors underline underline-offset-2">
                        Lupa password?
                    </button>
                    <div x-show="open" x-transition class="mt-2 text-sm text-gray-500">
                        Hubungi admin untuk reset password.
                        @if($adminWa)
                            <a href="https://wa.me/{{ preg_replace('/\D/', '', $adminWa) }}"
                                target="_blank"
                                class="font-semibold text-amber-600 hover:underline">
                                {{ $adminWa }}
                            </a>
                        @endif
                    </div>
                </div>
            </form>

            <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col items-center">
                <p class="text-[10px] text-gray-600 font-bold uppercase tracking-widest">
                    &copy; {{ date('Y') }} RS Prima Medika
                </p>
            </div>
        </div>
    </div>

    {{-- DECORATIVE BLOB (SOFT AMBER GLOW) --}}
    <div class="absolute top-0 right-0 -mt-20 -mr-20 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl"></div>
    <div class="absolute bottom-0 left-0 -mb-20 -ml-20 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl"></div>
</div>
