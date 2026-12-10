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
                        <label for="current-password" class="fi-fo-field-wrp-label block text-sm font-medium leading-6 text-gray-950 dark:text-white">
                            Password Saat Ini
                        </label>
                        <x-filament::input.wrapper class="mt-1" :valid="! $errors->has('current_password')">
                            <x-filament::input
                                id="current-password"
                                type="password"
                                wire:model="current_password"
                                autocomplete="current-password"
                                :aria-invalid="$errors->has('current_password') ? 'true' : null"
                                :aria-describedby="$errors->has('current_password') ? 'current-password-error' : null"
                            />
                        </x-filament::input.wrapper>
                        @error('current_password')
                            <p id="current-password-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div>
                    <label for="new-password" class="fi-fo-field-wrp-label block text-sm font-medium leading-6 text-gray-950 dark:text-white">
                        Password Baru
                        <span class="ml-1 text-xs font-normal text-gray-500">(minimal 10 karakter)</span>
                    </label>
                    <x-filament::input.wrapper class="mt-1" :valid="! $errors->has('new_password')">
                        <x-filament::input
                            id="new-password"
                            type="password"
                            wire:model="new_password"
                            autocomplete="new-password"
                            :aria-invalid="$errors->has('new_password') ? 'true' : null"
                            :aria-describedby="$errors->has('new_password') ? 'new-password-error' : null"
                        />
                    </x-filament::input.wrapper>
                    @error('new_password')
                        <p id="new-password-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="new-password-confirmation" class="fi-fo-field-wrp-label block text-sm font-medium leading-6 text-gray-950 dark:text-white">
                        Konfirmasi Password Baru
                    </label>
                    <x-filament::input.wrapper class="mt-1">
                        <x-filament::input
                            id="new-password-confirmation"
                            type="password"
                            wire:model="new_password_confirmation"
                            autocomplete="new-password"
                        />
                    </x-filament::input.wrapper>
                </div>
            </div>
        </x-filament::section>

        <x-filament::button type="submit" class="w-full">
            Simpan Password
        </x-filament::button>
    </form>
</x-filament-panels::page>
