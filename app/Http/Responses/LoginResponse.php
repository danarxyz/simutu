<?php

namespace App\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LoginResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LoginResponse implements Responsable
{
    public function toResponse($request): RedirectResponse | Redirector
    {
        $user = auth()->user();

        $url = match (true) {
            $user->hasAnyRole(['admin', 'manajemen']) => '/admin',
            $user->hasAnyRole(['unit_operator', 'unit_manager']) => '/unit',
            default => '/',
        };

        return redirect()->intended($url);
    }
}
