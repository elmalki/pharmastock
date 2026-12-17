<?php

namespace App\Http\Middleware;

use App\Support\Securite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un titulaire ou un pharmacien sans double authentification ne voit que son profil,
 * le temps de l'activer. Le compte de démonstration en est dispensé.
 */
class DoubleAuthObligatoire
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! Securite::doubleAuthExigee($user) || $user->two_factor_confirmed_at
            || $request->session()->has('demo_jeton') || $this->autorise($request)) {
            return $next($request);
        }

        $message = 'Activez la double authentification pour continuer : elle protège les données des patients.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('profile.show')->with('flash', ['banner' => $message, 'bannerStyle' => 'danger']);
    }

    private function autorise(Request $request): bool
    {
        return $request->routeIs('profile.show', 'logout', 'two-factor.*', 'password.confirm', 'password.confirmation',
            'user-password.update', 'user-profile-information.update', 'other-browser-sessions.destroy', 'current-user-photo.destroy')
            || $request->is('user/*', 'up', 'demo/*');
    }
}
