<div class="min-h-screen flex items-center justify-center relative overflow-hidden bg-gray-950">
    <script>
        document.title = '{{ filament()->getCurrentPanel()?->getId() === 'unit' ? 'Login Portal Unit — SIMUTU' : 'Login Portal Admin — SIMUTU' }}';
    </script>
    {{-- BACKGROUND IMAGE WITH OVERLAY --}}
    <div class="absolute inset-0 z-0 bg-gradient-to-br from-amber-700/60 via-gray-950/80 to-gray-950">
        <div class="absolute inset-0 bg-cover bg-center opacity-40" style="background-image: url('{{ asset('images/login-bg.webp') }}');"></div>
        <div class="absolute inset-0 bg-gradient-to-br from-amber-600/80 via-gray-950/90 to-gray-950"></div>
    </div>

    {{-- LOGIN CARD --}}
    <div class="relative z-10 w-full max-w-md px-6">
        <div class="bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-white/20 p-8 lg:p-10">
            {{-- BRANDING --}}
            <div class="text-center mb-10">
                <div class="flex flex-col items-center gap-2">
                    <img src="{{ asset('images/logo.png') }}" alt="SIMUTU" class="w-56 h-auto drop-shadow-lg">
                    <p class="text-lg font-semibold text-gray-800">
                        Portal <span class="text-amber-600">{{ str_replace('SIMUTU ', '', $this->getHeading()) }}</span>
                    </p>
                </div>
            </div>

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
                        Masuk ke Portal {{ str_replace('SIMUTU ', '', $this->getHeading()) }}
                    </x-filament::button>
                </div>

                @php $adminWa = \App\Models\Setting::get(\App\Enums\SettingKey::AdminWaNumber); @endphp
                <div class="text-center" x-data="{ open: false }">
                    <button type="button" @click="open = !open"
                        class="text-sm text-gray-400 hover:text-amber-600 transition-colors underline underline-offset-2">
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

            {{-- PANEL NAVIGATION --}}
            <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col items-center gap-4">
                @php
                    $currentPanel = filament()->getCurrentPanel()?->getId() ?? 'admin';
                    $targetPanel = $currentPanel === 'admin' ? 'unit' : 'admin';
                    $contextPrefix = $currentPanel === 'admin' ? 'Bukan admin?' : 'Bukan staf unit?';
                    $targetLabel = $currentPanel === 'admin' ? 'Masuk lewat Portal Unit' : 'Masuk lewat Portal Admin';
                    $targetUrl = url($targetPanel);
                @endphp

                <p class="text-sm text-gray-400">
                    {{ $contextPrefix }}
                    <a href="{{ $targetUrl }}" class="group inline-flex items-center gap-1 font-bold text-gray-700 underline underline-offset-2 hover:text-amber-600 transition-colors">
                        {{ $targetLabel }}
                        @svg('heroicon-m-arrow-right', 'w-3 h-3 transition-transform group-hover:translate-x-1')
                    </a>
                </p>

                <p class="text-[10px] text-gray-400 font-bold uppercase tracking-widest">
                    &copy; {{ date('Y') }} RS Prima Medika
                </p>
            </div>
        </div>
    </div>

    {{-- DECORATIVE BLOB (SOFT AMBER GLOW) --}}
    <div class="absolute top-0 right-0 -mt-20 -mr-20 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl"></div>
    <div class="absolute bottom-0 left-0 -mb-20 -ml-20 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl"></div>
</div>
