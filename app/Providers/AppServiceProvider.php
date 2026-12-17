<?php

namespace App\Providers;

use App\Models\JournalSecurite as J;
use Illuminate\Auth\Events;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events as F;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Administrateur')||$user->id==1 ? true : null;
        });

        // Mots de passe : 10 caractères au moins, lettres et chiffres (en production).
        Password::defaults(fn () => app()->isProduction() ? Password::min(10)->letters()->numbers() : Password::min(8));

        // Journal de sécurité.
        Event::listen(Events\Login::class, fn ($e) => J::noter('connexion', [], $e->user->id));
        Event::listen(Events\Logout::class, fn ($e) => $e->user && J::noter('deconnexion', [], $e->user->id));
        Event::listen(Events\Failed::class, fn ($e) => J::noter('connexion_echec', ['email' => mb_substr((string) ($e->credentials['email'] ?? ''), 0, 120)], $e->user?->id));
        Event::listen(Events\Lockout::class, fn ($e) => J::noter('blocage', ['email' => mb_substr((string) $e->request->input('email'), 0, 120)]));
        Event::listen(F\TwoFactorAuthenticationConfirmed::class, fn ($e) => J::noter('double_auth_activee', [], $e->user->id));
        Event::listen(F\TwoFactorAuthenticationDisabled::class, fn ($e) => J::noter('double_auth_desactivee', [], $e->user->id));
        Event::listen(F\TwoFactorAuthenticationFailed::class, fn ($e) => J::noter('double_auth_echec', [], $e->user->id));
        Event::listen(F\RecoveryCodesGenerated::class, fn ($e) => J::noter('codes_recuperation', [], $e->user->id));
        Event::listen(F\PasswordUpdatedViaController::class, fn ($e) => J::noter('mot_de_passe', [], $e->user->id));
    }
}
