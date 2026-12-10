<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ChangePassword extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'change-password';

    protected static ?string $title = 'Ganti Password';

    protected string $view = 'filament.pages.auth.change-password';

    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public bool $isTempPassword = false;

    public static function canAccess(): bool
    {
        return Auth::check();
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '/change-password';
    }

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->requiresPasswordChange()) {
            $this->redirect(Filament::getHomeUrl());

            return;
        }

        $this->isTempPassword = $user->temp_password_set_at !== null;
    }

    public function save(): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user instanceof User) {
            $this->redirect('/login');

            return;
        }

        $rules = [
            'new_password' => ['required', 'min:'.config('auth.password_min_length'), 'confirmed'],
        ];

        if (! $this->isTempPassword) {
            $rules['current_password'] = ['required', 'current_password:web'];
        }

        $this->validate($rules);

        if ($this->isTempPassword && Hash::check($this->new_password, $user->password)) {
            throw ValidationException::withMessages([
                'new_password' => 'Buat password baru yang berbeda dari password sementara.',
            ]);
        }

        $user->forceFill([
            'password' => $this->new_password,
            'password_change_required' => false,
            'password_changed_at' => now(),
            'temp_password_set_at' => null,
            'temp_password_expires_at' => null,
        ])->save();

        activity('auth')
            ->causedBy($user)
            ->performedOn($user)
            ->withProperties(['was_temp' => $this->isTempPassword])
            ->log('password_changed');

        $this->redirect(Filament::getHomeUrl());
    }
}
