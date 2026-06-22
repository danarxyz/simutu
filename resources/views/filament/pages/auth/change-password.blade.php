<x-filament-panels::page>
    <form wire:submit.prevent="save" novalidate class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">Ganti Password</x-slot>
            <x-slot name="description">
                @if ($isTempPassword)
                    Admin telah menyetel password sementara untuk Anda. Ganti sekarang untuk melanjutkan.
                @else
                    Anda diminta mengganti password sebelum melanjutkan.
                @endif
            </x-slot>

            <div class="space-y-4">
                @if (! $isTempPassword)
                    <div>
                        <label class="fi-fo-field-wrp-label block text-sm font-medium leading-6 text-gray-950 dark:text-white">
                            Password Saat Ini
                        </label>
                        <input
                            type="password"
                            wire:model="current_password"
                            autocomplete="current-password"
                            class="fi-input mt-1 block w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-950 shadow-sm focus:ring-2 focus:ring-primary-600 dark:border-white/10 dark:bg-white/5 dark:text-white"
                        />
                        @error('current_password')
                            <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div>
                    <label class="fi-fo-field-wrp-label block text-sm font-medium leading-6 text-gray-950 dark:text-white">
                        Password Baru
                        <span class="ml-1 text-xs font-normal text-gray-500">(minimal 10 karakter)</span>
                    </label>
                    <input
                        type="password"
                        wire:model="new_password"
                        autocomplete="new-password"
                        class="fi-input mt-1 block w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-950 shadow-sm focus:ring-2 focus:ring-primary-600 dark:border-white/10 dark:bg-white/5 dark:text-white"
                    />
                    @error('new_password')
                        <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="fi-fo-field-wrp-label block text-sm font-medium leading-6 text-gray-950 dark:text-white">
                        Konfirmasi Password Baru
                    </label>
                    <input
                        type="password"
                        wire:model="new_password_confirmation"
                        autocomplete="new-password"
                        class="fi-input mt-1 block w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-950 shadow-sm focus:ring-2 focus:ring-primary-600 dark:border-white/10 dark:bg-white/5 dark:text-white"
                    />
                </div>
            </div>
        </x-filament::section>

        <x-filament::button type="submit" class="w-full">
            Simpan Password
        </x-filament::button>
    </form>
</x-filament-panels::page>
