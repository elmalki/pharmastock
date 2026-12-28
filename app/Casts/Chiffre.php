<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Comme le cast « encrypted » (AES-256, clé APP_KEY), mais sans faire tomber la page :
 * une valeur vide reste vide, et une valeur restée en clair (ancienne saisie, import) est rendue telle quelle,
 * avec une ligne dans le journal pour la retrouver.
 */
class Chiffre implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::warning('Valeur non chiffrée lue', ['modele' => $model::class, 'id' => $model->getKey(), 'champ' => $key]);

            return $value;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::encryptString((string) $value);
    }
}
