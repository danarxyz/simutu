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
        activity('auth')
            ->withProperties([
                'ip'    => request()->ip(),
                'email' => $event->credentials['email'] ?? null,
            ])
            ->log('login_failed');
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
