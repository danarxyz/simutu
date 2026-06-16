<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class LogAuthEvent
{
    // Filament may fire Login event twice in one request — dedupe with static flag
    private static bool $loginLogged = false;
    private static bool $logoutLogged = false;

    public function handleLogin(Login $event): void
    {
        if (self::$loginLogged) {
            return;
        }
        self::$loginLogged = true;

        activity('auth')
            ->causedBy($event->user)
            ->withProperties([
                'ip'         => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log('login');
    }

    public function handleFailed(Failed $event): void
    {
        $identifier = $event->credentials['username'] ?? $event->credentials['email'] ?? null;
        $dbUser     = $identifier
            ? \App\Models\User::where('username', $identifier)->orWhere('nip', $identifier)->first()
            : null;

        activity('auth')
            ->performedOn($dbUser ?? new \App\Models\User)
            ->withProperties([
                'ip'              => request()->ip(),
                'identifier'      => $identifier,
                'attempts'        => $dbUser?->failed_login_attempts ?? 0,
                'soft_lock_count' => $dbUser?->soft_lock_count ?? 0,
            ])
            ->log('login_failed');

        // Log dedicated soft-lock event when account just got locked
        if ($dbUser?->lock_type === 'soft' && $dbUser->locked_at?->isCurrentMinute()) {
            activity('auth')
                ->performedOn($dbUser)
                ->withProperties([
                    'ip'              => request()->ip(),
                    'attempts'        => $dbUser->failed_login_attempts,
                    'soft_lock_count' => $dbUser->soft_lock_count,
                    'lock_expires_at' => $dbUser->lock_expires_at?->toIso8601String(),
                ])
                ->log('account_locked_soft');
        }
    }

    public function handleLogout(Logout $event): void
    {
        if (self::$logoutLogged) {
            return;
        }
        self::$logoutLogged = true;

        activity('auth')
            ->causedBy($event->user)
            ->withProperties(['ip' => request()->ip()])
            ->log('logout');
    }
}
