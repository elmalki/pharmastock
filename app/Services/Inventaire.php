<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\CommandeProduit;
use App\Models\MedicamentReference;
use App\Models\MouvementStock;
use App\Models\Produit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;

/**
 * Inventaire initial : le stock déjà présent dans l'officine le jour de l'installation.
 * Chaque boîte comptée devient un lot rattaché à un approvisionnement unique « INVENTAIRE » (déjà payé),
 * pour que la vente (FEFO), les péremptions et l'historique fonctionnent comme pour une vraie réception.
 */
class Inventaire
{
    public const BON = 'INVENTAIRE';

    public static function commande(): Commande
    {
        return Commande::firstOrCreate(
            ['n_bon' => self::BON],
            ['date' => now()->toDateString(), 'situation' => 'Payé', 'montantPaye' => 0],
        );
    }

    /**
     * Lit un code scanné : EAN-13 simple, ou GS1 DataMatrix (01 produit, 17 péremption, 10 lot).
     *
     * @return array{ean: string, expiration: ?string, lot: ?string}
     */
    public static function lireCode(string $brut): array
    {
        $code = trim(preg_replace('/^\][A-Za-z]\d/', '', trim($brut)));   // préfixe de symbologie (]d2, ]C1…)
        $ais = [];

        if (preg_match_all('/\((\d{2,4})\)([^(]*)/', $code, $m, PREG_SET_ORDER)) {          // forme lisible « (01)…(17)… »
            foreach ($m as [, $ai, $valeur]) {
                $ais[$ai] = trim($valeur);
            }
        } elseif (preg_match('/^01\d{14}/', $code)) {                                    // forme brute, GS (\x1D) entre champs variables
            $reste = $code;
            while ($reste !== '') {
                $reste = ltrim($reste, "\x1D");
                $ai = substr($reste, 0, 2);
                $fixe = ['01' => 14, '17' => 6, '11' => 6, '15' => 6][$ai] ?? null;
                if ($fixe) {
                    $ais[$ai] = substr($reste, 2, $fixe);
                    $reste = substr($reste, 2 + $fixe);
                } elseif (in_array($ai, ['10', '21'], true) || preg_match('/^71\d/', $reste)) {
                    $long = $ai === '71' ? 3 : 2;
                    $ai = substr($reste, 0, $long);
                    $fin = strpos($reste, "\x1D");
                    $ais[$ai] = $fin === false ? substr($reste, $long) : substr($reste, $long, $fin - $long);
                    $reste = $fin === false ? '' : substr($reste, $fin);
                } else {
                    break;
                }
            }
        }

        if (! isset($ais['01'])) {
            return ['ean' => preg_replace('/\s+/', '', $code), 'expiration' => null, 'lot' => null];
        }

        $gtin = $ais['01'];
        $expiration = null;
        if (preg_match('/^(\d{2})(\d{2})(\d{2})$/', $ais['17'] ?? '', $d) && (int) $d[2] >= 1 && (int) $d[2] <= 12) {
            $mois = Carbon::create(2000 + (int) $d[1], (int) $d[2], 1);
            $expiration = ((int) $d[3] === 0 ? $mois->endOfMonth() : $mois->day(min((int) $d[3], $mois->daysInMonth)))->toDateString();
        }

        return [
            'ean' => str_starts_with($gtin, '0') ? substr($gtin, 1) : $gtin,
            'expiration' => $expiration,
            'lot' => isset($ais['10']) ? mb_substr(trim($ais['10']), 0, 40) : null,
        ];
    }

    /** Produit de l'officine pour un code-barres ; une boîte du référentiel national devient une fiche produit. */
    public static function produitPourCode(string $ean): ?Produit
    {
        if ($ean === '') {
            return null;
        }
        if ($produit = Produit::where('barcode', $ean)->first()) {
            return $produit;
        }
        if (config('officine.type') === 'pharmacie' && $ref = MedicamentReference::where('code_ean', $ean)->first()) {
            return $ref->versProduit();
        }

        return null;
    }

    /** Prix d'achat connu (prix hospitalier du référentiel), à défaut rien. */
    public static function prixAchat(Produit $produit): ?float
    {
        $ph = $produit->barcode ? MedicamentReference::where('code_ean', $produit->barcode)->value('ph') : null;

        return $ph !== null ? (float) $ph : null;
    }

    /** Ajoute des boîtes comptées. Même produit + même lot + même date : la quantité s'additionne. */
    public static function ajouter(Produit $produit, int $qte, ?string $expiration, ?string $lot, ?float $prixVente = null): CommandeProduit
    {
        return DB::transaction(function () use ($produit, $qte, $expiration, $lot, $prixVente) {
            $commande = self::commande();
            $lot = $lot !== null && trim($lot) !== '' ? trim($lot) : null;

            if ($prixVente !== null && $prixVente > 0 && (float) $produit->prix_public !== $prixVente) {
                $produit->update(['prix_public' => $prixVente]);
            }
            $prix = $prixVente ?: ((float) $produit->prix_public ?: null);

            $existant = CommandeProduit::where('commande_id', $commande->id)->where('produit_id', $produit->id)
                ->where('n_lot', $lot)->where('expirationDate', $expiration)->lockForUpdate()->first();

            if ($existant) {
                $avant = (int) $existant->qte;
                $existant->update(['qte' => $avant + $qte, 'qte_achete' => (int) $existant->qte_achete + $qte, 'prix_vente' => $prix ?? $existant->prix_vente]);
                $ligne = $existant;
            } else {
                $avant = 0;
                $id = DB::table('commande_produit')->insertGetId([
                    'produit_id' => $produit->id,
                    'commande_id' => $commande->id,
                    'n_lot' => $lot,
                    'tva' => (int) config('officine.tva_defaut'),
                    'qte' => $qte,
                    'qte_achete' => $qte,
                    'prix_achat' => self::prixAchat($produit),
                    'prix_vente' => $prix,
                    'expirationDate' => $expiration,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $ligne = CommandeProduit::findOrFail($id);   // modèle « Pivot » : on le recharge pour connaître son id
            }

            MouvementStock::create([
                'lot_id' => $ligne->id,
                'produit_id' => $produit->id,
                'user_id' => auth()->id(),
                'type' => 'ajustement',
                'reference_type' => Commande::class,
                'reference_id' => $commande->id,
                'quantite' => $qte,
                'stock_avant' => $avant,
                'stock_apres' => $avant + $qte,
                'raison' => 'Inventaire initial',
            ]);

            return $ligne->fresh('produit');
        });
    }

    /**
     * Date de péremption saisie à la main ou lue dans Excel : « 08/27 », « 08/2027 », « 31/08/2027 »,
     * « 2027-08 », « 2027-08-31 » ou une date Excel. Mois seul = dernier jour du mois.
     */
    public static function lireDate(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        if (is_numeric($valeur) && (float) $valeur > 20000) {
            return Carbon::instance(DateExcel::excelToDateTimeObject((float) $valeur))->toDateString();
        }
        $v = trim((string) $valeur);
        $an = fn ($a) => strlen($a) === 2 ? 2000 + (int) $a : (int) $a;
        [$a, $mo, $j] = match (true) {
            (bool) preg_match('#^(\d{1,2})[/.\-](\d{2}|\d{4})$#', $v, $m) => [$an($m[2]), (int) $m[1], 0],
            (bool) preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', $v, $m) => [$an($m[3]), (int) $m[2], (int) $m[1]],
            (bool) preg_match('#^(\d{4})-(\d{1,2})$#', $v, $m) => [(int) $m[1], (int) $m[2], 0],
            (bool) preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $v, $m) => [(int) $m[1], (int) $m[2], (int) $m[3]],
            default => [0, 0, 0],
        };
        if ($a < 2000 || $a > 2100 || $mo < 1 || $mo > 12) {
            return null;
        }
        $mois = Carbon::create($a, $mo, 1);
        if ($j === 0) {
            return $mois->endOfMonth()->toDateString();   // mois seul = dernier jour du mois
        }

        return $j <= $mois->daysInMonth ? $mois->day($j)->toDateString() : null;
    }
}
