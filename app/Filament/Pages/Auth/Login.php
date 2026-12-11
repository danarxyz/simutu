<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\AuthLockService;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Models\Contracts\FilamentUser;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Custom Login page — login via username, bukan email.
 * Satu gerbang login untuk semua role; panel tujuan ditentukan LoginResponse.
 * Tidak ada batas jumlah percobaan salah password. ADR-017.
 */
class Login extends BaseLogin
{
    public function getHeading(): string
    {
        return 'SIMUTU';
    }

    public function getSubHeading(): string
    {
        return 'Sistem Informasi Mutu RS Prima Medika';
    }

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect('/');

            return;
        }

        parent::mount();
    }

    public function logout(): void
    {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirect('/login');
    }

    public function render(): View
    {
        return view('filament.pages.auth.login')
            ->layout('filament-panels::components.layout.base');
    }

    /**
     * Override form: ganti field email dengan username.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getUsernameFormComponent(),
                $this->getPasswordFormComponent(),
            ]);
    }

    protected function getUsernameFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Username atau NIP')
            ->required()
            ->autocomplete('off')
            ->autofocus();
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label(__('filament-panels::auth/pages/login.form.password.label'))
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required();
    }

    /**
     * Override credentials: gunakan username, bukan email.
     * ADR-017: harus via Auth facade, bukan Hash::check() langsung.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(array $data): array
    {
        $login = trim($data['username']);

        // Resolve NIP to username — allows login via either identifier
        $resolvedUsername = User::where('username', $login)
            ->orWhere('nip', $login)
            ->value('username') ?? $login;

        return [
            'username' => $resolvedUsername,
            'password' => $data['password'],
        ];
    }

    /**
     * Override error field: tampilkan di bawah password sesuai UX standar.
     */
    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'auth' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }

    /**
     * Override authenticate sepenuhnya:
     * - Tidak ada batas jumlah salah password: tanpa rate limit, tanpa kunci
     *   sementara. Kunci permanen (lock_type = 'hard') tetap berlaku karena itu
     *   tindakan sengaja admin, bukan akibat salah ketik.
     * - SIMUTU v1 tidak pakai MFA — logika MFA dihilangkan
     * - ADR-017: Auth::attemptWhen() via Filament guard
     */
    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();

        /** @var SessionGuard $authGuard */
        $authGuard = Filament::auth();
        $authProvider = $authGuard->getProvider(); /** @phpstan-ignore-line */
        $credentials = $this->getCredentialsFromFormData($data);

        // Resolve User for DB-level state checks (Layer 2)
        $dbUser = User::where('username', $credentials['username'])->first();
        $lockService = app(AuthLockService::class);

        if ($dbUser) {
            if ($dbUser->isHardLocked()) {
                $this->throwHardLockException();
            }

            if ($dbUser->hasTempPasswordExpired()) {
                $this->throwTempPasswordExpiredException();
            }
        }

        $user = $authProvider->retrieveByCredentials($credentials);

        if ((! $user) || (! $authProvider->validateCredentials($user, $credentials))) {
            // Percobaan gagal tetap tercatat di audit log (LogAuthEvent), tetapi
            // tidak lagi dihitung menuju penguncian akun.
            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwFailureValidationException();
        }

        if (! $authGuard->attemptWhen($credentials, function (Authenticatable $user): bool {
            if (! ($user instanceof FilamentUser)) {
                return true;
            }

            // Single login gateway — only check is_active here.
            // Panel routing handled by LoginResponse.
            return $user->is_active;
        }, false)) {
            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwFailureValidationException();
        }

        // Juga membersihkan sisa kunci sementara lama (mis. dari salah password
        // saat tanda tangan di Antrian TTD).
        $lockService->recordSuccessfulLogin($user);

        session()->regenerate();

        return app(LoginResponse::class);
    }

    protected function throwHardLockException(): never
    {
        throw ValidationException::withMessages([
            'auth' => 'Akun Anda dikunci. Hubungi admin unit untuk membuka kembali akses Anda.',
        ]);
    }

    protected function throwTempPasswordExpiredException(): never
    {
        throw ValidationException::withMessages([
            'auth' => 'Password sementara sudah tidak berlaku. Hubungi admin unit untuk reset ulang.',
        ]);
    }
}
