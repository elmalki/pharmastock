<?php

namespace App\Services;

use App\Models\Client;
use App\Models\MedicamentReference;
use App\Models\Organisme;
use App\Models\PriseEnCharge;
use App\Models\Produit;
use App\Models\Vente;

/**
 * Calcul de la part remboursée par un organisme et suivi du tiers payant.
 *
 * Règle : un médicament est couvert s'il figure au référentiel avec un taux de remboursement > 0.
 * La base est la base de remboursement du référentiel (prix_br, plafonnée au prix vendu) si l'organisme
 * calcule « sur la base », sinon le prix vendu. Part organisme = base × quantité × taux.
 */
class TiersPayant
{
    /**
     * @param  array<int, array{produit_id:int, qte:int|float, prix:int|float}>  $lignes
     */
    public static function calculer(Organisme $organisme, array $lignes, ?float $taux = null): array
    {
        $taux = $taux ?? $organisme->taux;
        $taux = max(0, min(100, $taux));
        $produits = Produit::withTrashed()->whereIn('id', array_column($lignes, 'produit_id'))->get(['id', 'label', 'barcode'])->keyBy('id');
        $refs = MedicamentReference::whereIn('code_ean', $produits->pluck('barcode')->filter()->all())
            ->get(['code_ean', 'prix_br', 'ppv', 'taux_remboursement'])->keyBy('code_ean');

        $detail = [];
        $total = 0;
        $remboursable = 0;
        foreach ($lignes as $l) {
            $qte = (float) $l['qte'];
            $prix = (float) $l['prix'];
            if ($qte <= 0) {
                continue;
            }
            $p = $produits[$l['produit_id']] ?? null;
            $ref = $p && $p->barcode ? ($refs[$p->barcode] ?? null) : null;
            $couvert = $ref && (int) $ref->taux_remboursement > 0;
            $base = $prix;
            if ($couvert && $organisme->base === 'pbr' && (float) $ref->prix_br > 0) {
                $base = min((float) $ref->prix_br, $prix);
            }
            $montant = round($qte * $prix, 2);
            $baseLigne = $couvert ? round($qte * $base, 2) : 0;
            $total += $montant;
            $remboursable += $baseLigne;
            $detail[] = [
                'produit_id' => (int) $l['produit_id'],
                'designation' => $p?->label,
                'code' => $p?->barcode,
                'qte' => $qte,
                'prix' => $prix,
                'base' => $couvert ? $base : 0,
                'couvert' => $couvert,
                'montant' => $montant,
                'part_organisme' => round($baseLigne * $taux / 100, 2),
            ];
        }
        $partOrganisme = round(array_sum(array_column($detail, 'part_organisme')), 2);

        return [
            'taux' => $taux,
            'lignes' => $detail,
            'montant_total' => round($total, 2),
            'montant_remboursable' => round($remboursable, 2),
            'part_organisme' => $partOrganisme,
            'part_patient' => round($total - $partOrganisme, 2),
            'tiers_payant' => $organisme->tiers_payant,
        ];
    }

    /** Lignes d'une vente enregistrée (une ligne par lot vendu). */
    public static function lignesVente(Vente $vente): array
    {
        return $vente->produits()->get()->map(fn ($p) => [
            'produit_id' => $p->id, 'qte' => (float) $p->pivot->qte, 'prix' => (float) $p->pivot->prix,
        ])->all();
    }

    /**
     * Enregistre la prise en charge d'une vente qui vient d'être créée ou modifiée.
     * En tiers payant, la part de l'organisme n'est pas due par le patient : elle sort du « reste » de la vente.
     */
    public static function enregistrer(Vente $vente, array $donnees): ?PriseEnCharge
    {
        $organisme = Organisme::find($donnees['organisme_id'] ?? null);
        if (! $organisme) {
            return null;
        }
        $taux = isset($donnees['taux']) && $donnees['taux'] !== '' ? (float) $donnees['taux'] : null;
        $calcul = self::calculer($organisme, self::lignesVente($vente), $taux);
        // La remise de la vente reste à la charge de la pharmacie : la part patient ne descend pas sous 0.
        $totalVente = (float) $vente->subtotal - (float) $vente->remise_amount;
        $partOrganisme = min($calcul['part_organisme'], max(0, $totalVente));

        $pec = PriseEnCharge::updateOrCreate(['vente_id' => $vente->id], [
            'organisme_id' => $organisme->id,
            'client_id' => $vente->client_id,
            'patient_nom' => $donnees['patient_nom'] ?? $vente->client?->nom,
            'immatriculation' => $donnees['immatriculation'] ?? null,
            'cin' => $donnees['cin'] ?? null,
            'beneficiaire' => $donnees['beneficiaire'] ?? null,
            'medecin_nom' => $donnees['medecin_nom'] ?? null,
            'medecin_inpe' => $donnees['medecin_inpe'] ?? null,
            'date_ordonnance' => $donnees['date_ordonnance'] ?? null,
            'code_fse' => $donnees['code_fse'] ?? null,
            'mode' => $organisme->tiers_payant ? 'tiers_payant' : 'feuille',
            'taux' => $calcul['taux'],
            'montant_total' => round($totalVente, 2),
            'montant_remboursable' => $calcul['montant_remboursable'],
            'part_organisme' => $partOrganisme,
            'part_patient' => round($totalVente - $partOrganisme, 2),
            'lignes' => $calcul['lignes'],
            'statut' => $organisme->tiers_payant ? 'a_facturer' : 'feuille',
        ]);

        if ($pec->mode === 'tiers_payant') {
            $reste = round(max(0, $totalVente - (float) $vente->montantPaye - $partOrganisme), 2);
            $vente->update(['reste' => $reste, 'statut' => $reste <= 0.009 ? 'payé' : 'partiel']);
        }

        // Le patient garde son organisme et son immatriculation pour la prochaine fois (pas le client « passager » n° 1).
        if ($vente->client_id && $vente->client_id !== 1 && ($client = Client::find($vente->client_id))) {
            $client->fill(array_filter([
                'organisme_id' => $organisme->id,
                'immatriculation' => $donnees['immatriculation'] ?? null,
                'cin' => $donnees['cin'] ?? null,
                'beneficiaire' => $donnees['beneficiaire'] ?? null,
            ]))->save();
        }

        return $pec;
    }

    /** L'organisme refuse le dossier : sa part redevient due par le patient. */
    public static function rejeter(PriseEnCharge $pec, string $motif): void
    {
        $pec->update(['statut' => 'rejete', 'motif_rejet' => $motif]);
        $vente = $pec->vente;
        if ($vente && $pec->mode === 'tiers_payant') {
            $vente->update(['reste' => round((float) $vente->reste + $pec->part_organisme, 2), 'statut' => 'partiel']);
        }
    }
}
