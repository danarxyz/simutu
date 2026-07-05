<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\AuthLockService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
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
 * Rate limit: 5x percobaan → lock 10 menit (600 detik). ADR-015, ADR-017.
 */
class Login extends BaseLogin
{
    public bool $wrongPanel = false;

    public string $correctPanelUrl = '';

    public string $correctPanelLabel = '';

    public string $currentPanelLabel = '';

    public function getHeading(): string
    {
        return match (Filament::getCurrentPanel()?->getId()) {
            'unit' => 'SIMUTU Unit',
            default => 'SIMUTU Admin',
        };
    }

    public function getSubHeading(): string
    {
        return match (Filament::getCurrentPanel()?->getId()) {
            'unit' => 'Portal operator & Penanggung Jawab Mutu Unit',
            default => 'Portal admin & manajemen',
        };
    }

    public function mount(): void
    {
        if (Auth::check()) {
            $user = Auth::user();
            $panel = Filament::getCurrentPanel();
            $panelId = $panel->getId();

            if ($user->canAccessPanel($panel)) {
                $this->redirect(Filament::getHomeUrl());

                return;
            }

            $otherPanelId = $panelId === 'admin' ? 'unit' : 'admin';

            $this->wrongPanel = true;
            $this->correctPanelUrl = url($otherPanelId);
            $this->correctPanelLabel = $otherPanelId === 'admin' ? 'Panel Admin' : 'Panel Unit';
            $this->currentPanelLabel = $panelId === 'admin' ? 'Panel Admin' : 'Panel Unit';

            return;
        }

        parent::mount();
    }

    public function logout(): void
    {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirect(Filament::getLoginUrl());
    }

    public function render(): View
    {
        if ($this->wrongPanel) {
            return view('filament.pages.auth.wrong-panel', [
                'user' => Auth::user(),
                'correctPanelUrl' => $this->correctPanelUrl,
                'correctPanelLabel' => $this->correctPanelLabel,
                'currentPanelLabel' => $this->currentPanelLabel,
            ])->layout('filament-panels::components.layout.simple');
        }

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
     * Rate limit key: username|ip — mencegah false positive (shared IP kantor)
     * dan false negative (distributed brute force lintas IP).
     */
    protected function getRateLimitKey($method, $component = null): string
    {
        $component ??= static::class;
        $identifier = strtolower(trim($this->data['username'] ?? ''));

        return 'livewire-rate-limiter:'.sha1($component.'|'.$method.'|'.request()->ip().'|'.$identifier);
    }

    /**
     * Override authenticate sepenuhnya:
     * - Gunakan decay 600 detik (10 menit), bukan default 60 detik
     * - SIMUTU v1 tidak pakai MFA — logika MFA dihilangkan
     * - ADR-017: Auth::attemptWhen() via Filament guard
     */
    public function authenticate(): ?LoginResponse
    {
        $rateLimitDisabled = app()->environment('local', 'testing') && (bool) config('auth.disable_login_rate_limit', false);

        if (! $rateLimitDisabled) {
            try {
                $this->rateLimit(5, 600);
            } catch (TooManyRequestsException $exception) {
                $this->getRateLimitedNotification($exception)?->send();

                return null;
            }
        }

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

            if ($dbUser->isSoftLocked()) {
                $this->throwSoftLockException($dbUser);
            }

            // Soft lock expired — auto-clear before validating
            if ($dbUser->lock_type === 'soft' && $dbUser->lock_expires_at?->isPast()) {
                $lockService->resetLock($dbUser);
                $dbUser->refresh();
            }

            if ($dbUser->hasTempPasswordExpired()) {
                $this->throwTempPasswordExpiredException();
            }
        }

        $user = $authProvider->retrieveByCredentials($credentials);

        if ((! $user) || (! $authProvider->validateCredentials($user, $credentials))) {
            // Increment counter BEFORE firing event so LogAuthEvent reads updated state
            if ($dbUser) {
                $lockService->recordFailedAttempt($dbUser);
                $dbUser->refresh();
            }

            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwProgressiveFailureException($dbUser);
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

        $lockService->recordSuccessfulLogin($user);

        session()->regenerate();

        return app(LoginResponse::class);
    }

    protected function throwProgressiveFailureException(?User $dbUser): never
    {
        $attempts = $dbUser?->failed_login_attempts ?? 0;

        $message = $attempts >= 4
            ? 'Username atau password salah. Butuh bantuan? Hubungi admin unit Anda.'
            : __('filament-panels::auth/pages/login.messages.failed');

        throw ValidationException::withMessages(['auth' => $message]);
    }

    protected function throwSoftLockException(User $dbUser): never
    {
        $lockedUntil = $dbUser->lock_expires_at?->format('H:i') ?? '-';

        throw ValidationException::withMessages([
            'auth' => "Terlalu banyak percobaan gagal. Akun dikunci sementara. Coba lagi setelah pukul {$lockedUntil}.",
        ]);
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
