<?php

namespace App\Filament\Pages\Auth;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Models\Contracts\FilamentUser;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;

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
            'unit'  => 'SIMUTU Unit',
            default => 'SIMUTU Admin',
        };
    }

    public function getSubHeading(): string
    {
        return match (Filament::getCurrentPanel()?->getId()) {
            'unit'  => 'Portal operator & manajer unit',
            default => 'Portal admin & manajemen',
        };
    }

    public function mount(): void
    {
        if (Auth::check()) {
            $user    = Auth::user();
            $panel   = Filament::getCurrentPanel();
            $panelId = $panel->getId();

            if ($user->canAccessPanel($panel)) {
                $this->redirect(Filament::getHomeUrl());
                return;
            }

            $otherPanelId = $panelId === 'admin' ? 'unit' : 'admin';

            $this->wrongPanel        = true;
            $this->correctPanelUrl   = url($otherPanelId);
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

    public function render(): \Illuminate\Contracts\View\View
    {
        if ($this->wrongPanel) {
            return view('filament.pages.auth.wrong-panel', [
                'user'               => Auth::user(),
                'correctPanelUrl'    => $this->correctPanelUrl,
                'correctPanelLabel'  => $this->correctPanelLabel,
                'currentPanelLabel'  => $this->currentPanelLabel,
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
                $this->getRememberFormComponent(),
            ]);
    }

    protected function getUsernameFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Username / NIP')
            ->required()
            ->autocomplete('username')
            ->autofocus();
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
        $login = $data['username'];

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
     * Override error field: arahkan ke data.username, bukan data.email.
     */
    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.username' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }

    /**
     * Override authenticate sepenuhnya:
     * - Gunakan decay 600 detik (10 menit), bukan default 60 detik
     * - SIMUTU v1 tidak pakai MFA — logika MFA dihilangkan
     * - ADR-017: Auth::attemptWhen() via Filament guard
     */
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5, 600);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        /** @var SessionGuard $authGuard */
        $authGuard = Filament::auth();
        $authProvider = $authGuard->getProvider(); /** @phpstan-ignore-line */
        $credentials = $this->getCredentialsFromFormData($data);

        $user = $authProvider->retrieveByCredentials($credentials);

        if ((! $user) || (! $authProvider->validateCredentials($user, $credentials))) {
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
        }, $data['remember'] ?? false)) {
            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwFailureValidationException();
        }

        session()->regenerate();

        return app(LoginResponse::class);
    }
}
