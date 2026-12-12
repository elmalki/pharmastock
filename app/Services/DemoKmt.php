<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Échanges avec le service de codes démo de kmt-service.com (clé X-Cle-App, jamais affichée). */
class DemoKmt
{
    /** @return array{code: ?string, expire: ?string}|null Jeton valable pour cette application, sinon null. */
    public function verifier(string $jeton): ?array
    {
        if (! config('demo.cle') || $jeton === '' || strlen($jeton) > 500) {
            return null;
        }
        try {
            $r = Http::timeout(5)->acceptJson()->withHeaders(['X-Cle-App' => config('demo.cle')])
                ->post(config('demo.service').'/api/demo/verifier', ['jeton' => $jeton]);
        } catch (\Throwable) {
            return null;
        }
        if (! $r->ok() || $r->json('ok') !== true || ($r->json('app') && $r->json('app') !== config('demo.app'))) {
            return null;
        }

        return ['code' => $r->json('code'), 'expire' => $r->json('expire')];
    }

    /** Envoi silencieux d'un lot d'événements : un échec ne gêne jamais le visiteur. */
    public function envoyer(string $jeton, array $evenements): void
    {
        if (! config('demo.cle') || ! $evenements) {
            return;
        }
        foreach (array_chunk($evenements, 200) as $lot) {
            try {
                Http::timeout(2)->acceptJson()->withHeaders(['X-Cle-App' => config('demo.cle')])
                    ->post(config('demo.service').'/api/demo/evenements', ['jeton' => $jeton, 'evenements' => $lot]);
            } catch (\Throwable) {
            }
        }
    }
}
