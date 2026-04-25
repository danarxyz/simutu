<x-filament-panels::page.simple>
    <div class="flex flex-col items-center gap-6 py-4 text-center">

        <div class="flex items-center justify-center w-16 h-16 rounded-full bg-warning-100">
            <x-heroicon-o-exclamation-triangle class="w-8 h-8 text-warning-600" />
        </div>

        <div class="space-y-1">
            <h2 class="text-lg font-semibold text-gray-900">Anda sudah login</h2>
            <p class="text-sm text-gray-500">
                Sesi aktif sebagai:
            </p>
            <p class="text-base font-semibold text-gray-800">{{ $user->name }}</p>
            <p class="text-sm text-gray-500">
                Role:
                <span class="font-semibold text-gray-700">
                    {{ $user->getRoleNames()->map(fn($r) => match($r) {
                        'admin'          => 'Admin',
                        'direktur'       => 'Direktur',
                        'unit_operator'  => 'Unit Operator',
                        'unit_manager'   => 'Unit Manager',
                        default          => $r,
                    })->join(', ') }}
                </span>
            </p>
            <p class="text-sm text-gray-500 pt-1">
                Role ini tidak memiliki akses ke <span class="font-semibold text-gray-700">{{ $currentPanelLabel }}</span>.
            </p>
        </div>

        <div class="w-full space-y-3">
            <a href="{{ $correctPanelUrl }}"
               class="flex items-center justify-center w-full gap-2 rounded-lg bg-primary-600 hover:bg-primary-700 px-4 py-2.5 text-sm font-semibold text-white transition">
                <x-heroicon-s-arrow-right-circle class="w-4 h-4" />
                Buka {{ $correctPanelLabel }}
            </a>

            <button
                wire:click="logout"
                class="flex items-center justify-center w-full gap-2 rounded-lg border border-gray-300 hover:bg-gray-50 px-4 py-2.5 text-sm font-medium text-gray-700 transition">
                <x-heroicon-s-arrow-left-on-rectangle class="w-4 h-4" />
                Logout &amp; Login ulang di sini
            </button>
        </div>

    </div>
</x-filament-panels::page.simple>
