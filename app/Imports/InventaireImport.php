<?php

namespace App\Imports;

use App\Models\Produit;
use App\Services\Inventaire;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Fichier d'inventaire : Code-barres, Désignation, Quantité, Péremption, Lot, Prix de vente.
 * Produit retrouvé par code-barres, puis référentiel national, puis désignation exacte ; sinon créé s'il a un prix.
 * Les lignes sans quantité sont ignorées. Rien n'est écrasé : chaque ligne ajoute des boîtes.
 */
class InventaireImport implements ToCollection, WithHeadingRow
{
    public array $rapport = ['ajoutees' => 0, 'boites' => 0, 'creees' => 0, 'ignorees' => 0, 'erreurs' => []];

    public function collection(Collection $lignes): void
    {
        foreach ($lignes as $i => $brut) {
            $numero = $i + 2;   // ligne Excel (en-tête = 1)
            $l = $this->colonnes($brut->toArray());

            $qte = $l['quantite'];
            if ($qte === null || $qte === '' || (float) $qte == 0) {
                $this->rapport['ignorees']++;
                continue;
            }
            if (! is_numeric($qte) || (float) $qte < 0 || floor((float) $qte) != (float) $qte) {
                $this->erreur($numero, "quantité « {$qte} » invalide");
                continue;
            }

            $expiration = Inventaire::lireDate($l['peremption']);
            if ($l['peremption'] !== null && $l['peremption'] !== '' && ! $expiration) {
                $this->erreur($numero, "péremption « {$l['peremption']} » illisible (exemple : 08/27)");
                continue;
            }

            $code = $this->code($l['code']);
            $prix = is_numeric($l['prix']) ? (float) $l['prix'] : null;
            $produit = Inventaire::produitPourCode($code)
                ?? ($l['designation'] ? Produit::where('label', trim((string) $l['designation']))->first() : null);

            if (! $produit) {
                if (! $l['designation'] || ! $prix) {
                    $this->erreur($numero, 'produit inconnu'.($code ? " ({$code})" : '').' : indiquez la désignation et le prix pour le créer');
                    continue;
                }
                $produit = Produit::create(['barcode' => $code ?: null, 'label' => trim((string) $l['designation']), 'prix_public' => $prix,
                    'perissable' => true, 'generated' => false, 'unite' => 1]);
                $this->rapport['creees']++;
            }

            Inventaire::ajouter($produit, (int) $qte, $expiration, $l['lot'] !== null ? (string) $l['lot'] : null, $prix);
            $this->rapport['ajoutees']++;
            $this->rapport['boites'] += (int) $qte;
        }
    }

    /** En-têtes tolérants : « Qté », « Quantité », « Date de péremption », « PPV »… */
    private function colonnes(array $ligne): array
    {
        $trouve = function (array $prefixes) use ($ligne) {
            foreach ($ligne as $cle => $valeur) {
                $cle = Str::slug((string) $cle, '_');
                foreach ($prefixes as $p) {
                    if (str_starts_with($cle, $p)) {
                        return is_string($valeur) ? trim($valeur) : $valeur;
                    }
                }
            }

            return null;
        };

        return [
            'code' => $trouve(['code', 'ean', 'barcode', 'cip']),
            'designation' => $trouve(['designation', 'produit', 'libelle', 'label', 'nom']),
            'quantite' => $trouve(['quantite', 'qte', 'qty', 'stock']),
            'peremption' => $trouve(['peremption', 'date_de_peremption', 'expiration', 'dlc', 'date_exp', 'exp']),
            'lot' => $trouve(['lot', 'n_lot', 'numero_de_lot']),
            'prix' => $trouve(['prix_de_vente', 'prix', 'ppv', 'pv']),
        ];
    }

    /** 6118000010013 lu par Excel comme 6.118000010013E+12 : on remet les chiffres. */
    private function code(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        if (is_float($v) || is_int($v)) {
            return sprintf('%.0f', $v);
        }

        return preg_replace('/\s+/', '', (string) $v);
    }

    private function erreur(int $ligne, string $motif): void
    {
        if (count($this->rapport['erreurs']) < 200) {
            $this->rapport['erreurs'][] = ['ligne' => $ligne, 'motif' => $motif];
        }
    }
}
