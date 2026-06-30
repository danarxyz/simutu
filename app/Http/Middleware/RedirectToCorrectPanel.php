<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectToCorrectPanel
{
    public function handle(Request $request, Closure $next, string $panelId): Response
    {
        // Skip login/logout pages to avoid redirect loops
        if ($request->is("{$panelId}/login") || $request->is("{$panelId}/logout")) {
            return $next($request);
        }

        if (! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        $canAccess = match ($panelId) {
            'admin' => $user->hasAnyRole(['admin', 'manajemen']),
            'unit'  => $user->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit']),
            default => false,
        };

        if ($canAccess) {
            return $next($request);
        }

        // Wrong panel — send to this panel's login page (Login.php will show wrong-panel UI)
        return redirect("/{$panelId}/login");
    }
}
