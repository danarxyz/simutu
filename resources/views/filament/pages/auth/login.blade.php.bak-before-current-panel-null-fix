<div class="min-h-screen flex items-center justify-center relative overflow-hidden bg-gray-950">
    {{-- BACKGROUND IMAGE WITH OVERLAY --}}
    <div class="absolute inset-0 z-0">
        <div class="absolute inset-0 bg-cover bg-center opacity-40" style="background-image: url('https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&q=80&w=2000');"></div>
        <div class="absolute inset-0 bg-gradient-to-br from-amber-600/80 via-gray-950/90 to-gray-950"></div>
    </div>

    {{-- LOGIN CARD --}}
    <div class="relative z-10 w-full max-w-md px-6">
        <div class="bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-white/20 p-8 lg:p-10">
            {{-- BRANDING --}}
            <div class="text-center mb-10">
                <div class="flex flex-col items-center justify-center">
                    <div class="flex items-center gap-3">
                        <h1 class="text-5xl font-black text-gray-900 tracking-tighter">
                            SI<span class="text-amber-600">MUTU</span>
                        </h1>
                        <span class="text-sm font-black text-gray-400 uppercase tracking-widest leading-none">
                            {{ str_replace('SIMUTU ', '', $this->getHeading()) }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- FORM --}}
            <form wire:submit="authenticate" class="space-y-6">
                {{ $this->form }}

                <div class="pt-2">
                    <x-filament::button 
                        type="submit" 
                        color="amber" 
                        size="xl"
                        class="w-full py-3 bg-amber-600 hover:bg-amber-500 shadow-md font-bold text-white transition-all"
                    >
                        Masuk ke Sistem
                    </x-filament::button>
                </div>
            </form>

            {{-- PANEL NAVIGATION --}}
            <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col items-center gap-4">
                @php
                    $currentPanel = filament()->getCurrentPanel()->getId();
                    $targetPanel = $currentPanel === 'admin' ? 'unit' : 'admin';
                    $targetLabel = $currentPanel === 'admin' ? 'Masuk ke Portal Unit' : 'Masuk ke Portal Admin';
                    $targetUrl = url($targetPanel);
                @endphp
                
                <a href="{{ $targetUrl }}" class="group flex items-center gap-2 text-sm font-bold text-gray-500 hover:text-amber-600 transition-colors">
                    @if($currentPanel === 'admin')
                        @svg('heroicon-m-users', 'w-4 h-4')
                    @else
                        @svg('heroicon-m-shield-check', 'w-4 h-4')
                    @endif
                    {{ $targetLabel }}
                    @svg('heroicon-m-arrow-right', 'w-3 h-3 transition-transform group-hover:translate-x-1')
                </a>

                <p class="text-[10px] text-gray-400 font-bold uppercase tracking-widest">
                    &copy; {{ date('Y') }} SIMUTU Enterprise
                </p>
            </div>
        </div>
    </div>

    {{-- DECORATIVE BLOB (SOFT AMBER GLOW) --}}
    <div class="absolute top-0 right-0 -mt-20 -mr-20 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl"></div>
    <div class="absolute bottom-0 left-0 -mb-20 -ml-20 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl"></div>
</div>
