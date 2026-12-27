<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vente;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Liaison avec Dwayno (une clé par caisse, créée dans Dwayno → Réglages → Caisses reliées).
 * - Pharmacie : reconnaître le patient (allergies) et transmettre la vente pour son relevé mutuelle. Jamais de points.
 * - Parapharmacie : reconnaître le client, ses points et ses bons ; l'achat donne des points.
 * Si Dwayno ne répond pas, la vente se fait quand même : l'envoi est refait plus tard (pharmastock:dwayno-envoyer).
 */
class Dwayno
{
    public function actif(): bool
    {
        return filled(config('officine.dwayno.url')) && filled(config('officine.dwayno.cle'));
    }

    public function estPara(): bool
    {
        return config('officine.type') === 'parapharmacie';
    }

    /** Appel brut : renvoie [code HTTP, JSON]. Code 0 = Dwayno injoignable. */
    public function appel(string $methode, string $chemin, array $donnees = []): array
    {
        if (! $this->actif()) {
            return [0, ['message' => 'Lfarmaçien Patients non relié (DWAYNO_URL, DWAYNO_CLE).']];
        }
        try {
            /** @var Response $r */
            $r = $this->http()->{$methode}($chemin, $donnees);

            return [$r->status(), $r->json() ?? []];
        } catch (ConnectionException $e) {
            Log::warning('Dwayno injoignable : '.$e->getMessage());

            return [0, ['message' => 'Lfarmaçien Patients ne répond pas. La vente reste possible ; les points seront envoyés plus tard.']];
        }
    }

    /**
     * Transmet une vente reconnue (une seule fois : Dwayno ignore un ticket déjà reçu).
     * Retourne true si c'est fait (ou si Dwayno a répondu qu'il n'y a rien à garder).
     */
    public function envoyerVente(Vente $vente): bool
    {
        if (! $vente->dwayno_client_id || $vente->dwayno_envoye_le) {
            return true;
        }
        $vente->loadMissing('produits');
        $total = round((float) $vente->subtotal - (float) $vente->remise_amount, 2);
        $lignes = $vente->produits->map(fn ($p) => array_filter([
            'nom' => mb_substr($p->label, 0, 160),
            'qte' => (float) $p->pivot->qte,
            'prix' => (float) $p->pivot->prix,
            'duree_jours' => $this->estPara() && $p->duree_usage_jours >= 5 ? (int) $p->duree_usage_jours : null,
        ], fn ($v) => $v !== null))->values()->all();

        [$code, $json] = $this->appel('post', $this->estPara() ? 'achats' : 'ventes', [
            'client_id' => $vente->dwayno_client_id,
            'reference' => $vente->n_facture ?: 'V'.$vente->id,
            'montant_dh' => max(0, $total),
            'date' => $vente->date?->toDateString(),
            'lignes' => $lignes,
        ]);

        if (in_array($code, [200, 201, 202], true)) {
            $vente->forceFill(['dwayno_envoye_le' => now(), 'dwayno_erreur' => $code === 202 ? ($json['raison'] ?? null) : null])->saveQuietly();

            return true;
        }
        $vente->forceFill(['dwayno_erreur' => mb_substr(($code ?: 'injoignable').' : '.($json['message'] ?? ''), 0, 255)])->saveQuietly();

        return false;
    }

    /**
     * Lien de connexion unique vers Lfarmaçien Patients (valable 60 s, utilisable une fois).
     * Le compte est trouvé par email dans la pharmacie de la clé, ou créé la première fois.
     * Renvoie [url ou null, message d'erreur].
     */
    public function lienConnexion(User $user, string $retour): array
    {
        [$code, $json] = $this->appel('post', 'connexion', [
            'email' => $user->email,
            'nom' => $user->name,
            'role' => $user->hasRole('Administrateur') ? 'titulaire' : 'assistant',
            'retour' => $retour,
        ]);

        if ($code === 200 && filled($json['url'] ?? null)) {
            return [$json['url'], null];
        }
        if ($code === 0) {
            return [null, 'Lfarmaçien Patients ne répond pas pour le moment. Réessayez dans un instant.'];
        }

        return [null, $json['message'] ?? 'Connexion impossible (erreur '.$code.').'];
    }

    /** Vente supprimée : elle sort du relevé (pharmacie) ou ses points sont repris (parapharmacie). */
    public function annulerVente(Vente $vente): void
    {
        if ($vente->dwayno_client_id && $vente->dwayno_envoye_le) {
            $this->appel('post', $this->estPara() ? 'achats/annuler' : 'ventes/annuler', ['reference' => $vente->n_facture ?: 'V'.$vente->id]);
        }
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('officine.dwayno.url').'/api/caisse/v1/')
            ->withToken(config('officine.dwayno.cle'))
            ->acceptJson()
            ->timeout(config('officine.dwayno.timeout'))
            ->connectTimeout(3);
    }
}
