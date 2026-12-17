<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\Vente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Alertes de l'application du chef : chaque vente et chaque approvisionnement
 * vont dans le fil (table chef_alertes), puis partent en notification push (FCM)
 * après la réponse, si le compte de service Firebase est déposé sur le serveur.
 * Une erreur ici ne bloque jamais la vente ni la commande.
 */
class NotifChef
{
    public static function vente(Vente $vente): void
    {
        $total = (float) ($vente->subtotal ?? 0) - (float) ($vente->remise_amount ?? 0);
        // Jamais le nom du patient : la notification passe par Google (Firebase), hors du Maroc.
        $corps = self::mad($total).((float) $vente->reste > 0 ? ' · reste '.self::mad((float) $vente->reste) : '');
        self::publier('vente', 'Vente #'.$vente->n_facture, $corps, $total, $vente->id);
    }

    public static function appro(Commande $commande): void
    {
        $lignes = DB::table('commande_produit')->where('commande_id', $commande->id);
        $total = (float) (clone $lignes)->selectRaw('COALESCE(SUM(prix_achat * qte_achete), 0) as v')->value('v');
        $nb = (clone $lignes)->count();
        $fournisseur = optional($commande->fournisseur)->societe ?? 'Fournisseur';
        $corps = $fournisseur.' · bon '.$commande->n_bon.' · '.$nb.' produit'.($nb > 1 ? 's' : '').' · '.self::mad($total);
        self::publier('appro', 'Approvisionnement reçu', $corps, $total, $commande->id);
    }

    public static function publier(string $type, string $titre, string $corps, ?float $montant, ?int $ref): void
    {
        try {
            $id = DB::table('chef_alertes')->insertGetId([
                'type' => $type, 'titre' => mb_substr($titre, 0, 250), 'corps' => mb_substr($corps, 0, 250),
                'montant' => $montant, 'ref_id' => $ref, 'created_at' => now(),
            ]);
            // Rétention bornée : 90 jours de fil suffisent.
            if ($id % 200 === 0) {
                DB::table('chef_alertes')->where('created_at', '<', now()->subDays(90))->delete();
            }
            app()->terminating(fn () => self::pousser($type, $titre, $corps, $id));
        } catch (\Throwable $e) {
            Log::warning('NotifChef : '.$e->getMessage());
        }
    }

    /** Envoi FCM (HTTP v1) à tous les téléphones enregistrés. */
    public static function pousser(string $type, string $titre, string $corps, int $id): void
    {
        try {
            $compte = self::compte();
            if (! $compte) {
                return;
            }
            $acces = self::jetonAcces($compte);
            if (! $acces) {
                return;
            }
            $url = 'https://fcm.googleapis.com/v1/projects/'.$compte['project_id'].'/messages:send';
            foreach (DB::table('chef_appareils')->pluck('jeton_fcm', 'id') as $appareil => $jeton) {
                $r = Http::withToken($acces)->timeout(3)->post($url, ['message' => [
                    'token' => $jeton,
                    'notification' => ['title' => $titre, 'body' => $corps],
                    'data' => ['type' => $type, 'alerte_id' => (string) $id],
                    'android' => ['priority' => 'high', 'notification' => ['channel_id' => $type === 'vente' ? 'ventes' : 'appro']],
                ]]);
                // Application désinstallée ou jeton périmé : on oublie ce téléphone.
                if ($r->status() === 404 || ($r->status() === 400 && str_contains($r->body(), 'UNREGISTERED'))) {
                    DB::table('chef_appareils')->where('id', $appareil)->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('NotifChef push : '.$e->getMessage());
        }
    }

    /** Compte de service Firebase déposé par l'utilisateur (jamais dans git). */
    public static function compte(): ?array
    {
        $chemin = config('chef.fcm_compte');
        if (! $chemin || ! is_readable($chemin)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($chemin), true);

        return isset($json['project_id'], $json['client_email'], $json['private_key']) ? $json : null;
    }

    private static function jetonAcces(array $compte): ?string
    {
        if ($jeton = Cache::get('chef_fcm_acces')) {
            return $jeton;
        }
        $jeton = (function () use ($compte) {
            $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $maintenant = time();
            $entete = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $charge = $b64(json_encode([
                'iss' => $compte['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $maintenant, 'exp' => $maintenant + 3600,
            ]));
            if (! openssl_sign("$entete.$charge", $signature, $compte['private_key'], 'sha256WithRSAEncryption')) {
                return null;
            }
            $r = Http::asForm()->timeout(5)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "$entete.$charge.".$b64($signature),
            ]);

            return $r->successful() ? $r->json('access_token') : null;
        })();
        if ($jeton) {
            Cache::put('chef_fcm_acces', $jeton, 3000);
        }

        return $jeton;
    }

    private static function mad(float $v): string
    {
        return number_format($v, 2, ',', ' ').' MAD';
    }
}
