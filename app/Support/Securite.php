<?php

namespace App\Support;

use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class Securite
{
    /** La double authentification est-elle exigée pour ce compte ? */
    public static function doubleAuthExigee(User $user): bool
    {
        return (bool) config('securite.double_auth_obligatoire')
            && ($user->id === 1 || $user->hasAnyRole(config('securite.double_auth_roles')));
    }

    /** Vérifie un code à 6 chiffres ou un code de récupération (consommé). */
    public static function verifierCode(User $user, string $code): bool
    {
        $code = trim($code);
        if ($code === '' || ! $user->two_factor_secret) {
            return false;
        }
        if (preg_match('/^\d{6}$/', $code)) {
            return app(TwoFactorAuthenticationProvider::class)
                ->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);
        }
        if (in_array($code, $user->recoveryCodes(), true)) {
            $user->replaceRecoveryCode($code);

            return true;
        }

        return false;
    }
}
