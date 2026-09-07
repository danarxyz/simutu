<?php

namespace App\Http\Responses;

use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LoginResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        /** @var User $user */
        $user = auth()->user();

        $panelPath = $user->homePanelPath();

        // Tidak punya panel manapun: logout agar tidak terjebak di halaman kosong.
        if ($panelPath === null) {
            auth()->logout();
            session()->invalidate();
            session()->regenerateToken();

            return redirect('/login');
        }

        // Forced redirect before anything else — user must change password
        if ($user->requiresPasswordChange()) {
            return redirect("{$panelPath}/change-password");
        }

        $intended = session('url.intended');

        if ($intended && $this->isValidIntended($intended, $request, $panelPath)) {
            return redirect()->intended($panelPath);
        }

        if ($intended) {
            session()->forget('url.intended');
        }

        return redirect($panelPath);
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
