@php
    $role      = $user->getRoleNames()->first();
    $unitName  = $user->units->first()?->name;
    $panelSlug = strtoupper(str_replace('Panel ', '', $currentPanelLabel));
    $panelSub  = $panelSlug === 'ADMIN' ? 'Portal admin & manajemen' : 'Portal operator & manajer unit';

    $roleLabel = match($role) {
        'admin'         => 'Admin · Komite Mutu',
        'manajemen'     => 'Manajemen',
        'pengisi_data_unit'    => 'Operator Unit' . ($unitName ? " · {$unitName}" : ''),
        'penanggungjawab_unit' => 'Manajer Unit' . ($unitName ? " · {$unitName}" : ''),
        default         => $role ?? '—',
    };

    $words    = collect(explode(' ', $user->name))->filter();
    $initials = $words->take(2)->map(fn($w) => strtoupper($w[0]))->join('');
@endphp

<div class="flex flex-col gap-5 py-2 max-w-sm mx-auto w-full">

    {{-- Branding --}}
    <div class="text-center mb-1">
        <div class="flex items-center justify-center gap-3 mb-1">
            <span class="text-3xl font-black tracking-tighter text-gray-900">
                SI<span class="text-amber-600">MUTU</span>
            </span>
            <span class="text-sm font-black text-gray-400 uppercase tracking-widest leading-none">
                {{ $panelSlug }}
            </span>
        </div>
        <p class="text-xs text-gray-400">{{ $panelSub }}</p>
    </div>

    {{-- User card --}}
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-5">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-full bg-amber-200 flex items-center justify-center text-sm font-semibold text-amber-900 shrink-0">
                {{ $initials }}
            </div>
            <div>
                <p class="text-sm font-semibold text-gray-900 leading-tight">{{ $user->name }}</p>
                <p class="text-xs text-amber-800 mt-0.5">{{ $roleLabel }}</p>
            </div>
        </div>

        <div class="pt-4 border-t border-amber-200 text-sm text-amber-900 leading-relaxed">
            <x-heroicon-s-information-circle class="w-4 h-4 inline-block -mt-0.5 mr-1" />
            Akun ini tidak memiliki akses ke <span class="font-semibold">{{ $currentPanelLabel }}</span>.
            Gunakan <span class="font-semibold">{{ $correctPanelLabel }}</span> untuk melanjutkan.
        </div>
    </div>

    {{-- Actions --}}
    <div class="space-y-2.5">
        <a
            href="{{ $correctPanelUrl }}"
            class="flex items-center justify-center w-full gap-2 rounded-xl bg-amber-600 hover:bg-amber-500 px-4 py-3 text-sm font-semibold text-white transition-colors"
        >
            <x-heroicon-s-arrow-right-circle class="w-4 h-4" />
            Buka {{ $correctPanelLabel }}
        </a>

        <button
            wire:click="logout"
            class="flex items-center justify-center w-full gap-2 rounded-xl border border-gray-200 px-4 py-3 text-sm font-medium text-gray-600 bg-transparent hover:bg-gray-50 transition-colors"
        >
            <x-heroicon-s-arrow-left-on-rectangle class="w-4 h-4" />
            Keluar &amp; masuk sebagai akun lain
        </button>
    </div>

</div>
