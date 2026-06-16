<?php

namespace App\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LoginResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LoginResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $user = auth()->user();

        $defaultUrl = match (true) {
            $user->hasAnyRole(['admin', 'manajemen']) => '/admin',
            $user->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit']) => '/unit',
            default => '/',
        };

        // Forced redirect before anything else — user must change password
        if ($user->requiresPasswordChange()) {
            $panelPath = match (true) {
                $user->hasAnyRole(['admin', 'manajemen']) => 'admin',
                $user->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit']) => 'unit',
                default => 'admin',
            };

            return redirect("/{$panelPath}/change-password");
        }

        $intended = session('url.intended');

        if ($intended && $this->isValidIntended($intended, $request, $defaultUrl)) {
            return redirect()->intended($defaultUrl);
        }

        if ($intended) {
            session()->forget('url.intended');
        }

        return redirect($defaultUrl);
    }

    private function isValidIntended(string $url, $request, string $panelPath): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if ($host !== null && $host !== $request->getHost()) {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH) ?? '';

        return str_starts_with($path, $panelPath);
    }
}
