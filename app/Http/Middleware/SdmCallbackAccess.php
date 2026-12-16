<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep ordinary SSO callbacks guest-only, while allowing the callback that
 * returns from password reauthentication for an already signed-in SIMUTU user.
 */
class SdmCallbackAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $actorId = $request->session()->get('sdm.signature.actor');
        $state = $request->session()->get('sdm.signature.state');

        if (is_int($actorId) && $actorId === $user->id && is_string($state) && $state !== '') {
            return $next($request);
        }

        return redirect()->to($user->homePanelPath() ?? '/login');
    }
}
