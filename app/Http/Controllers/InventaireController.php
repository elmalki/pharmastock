<?php

namespace App\Http\Controllers;

use App\Exports\InventaireModeleExport;
use App\Imports\InventaireImport;
use App\Models\CommandeProduit;
use App\Models\Produit;
use App\Services\Inventaire;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

/** Inventaire initial : scan boîte par boîte (téléphone ou douchette) ou import d'un fichier Excel. */
class InventaireController extends Controller
{
    public function index()
    {
        return Inertia::render('Inventaire/Index', [
            'lignes' => $this->lignes(),
            'stats' => $this->stats(),
        ]);
    }

    /** Code scanné → produit (créé depuis le référentiel si besoin), avec la date et le lot du DataMatrix. */
    public function scan(Request $request)
    {
        $request->validate(['code' => 'required|string|max:200']);
        $lu = Inventaire::lireCode($request->string('code'));
        $produit = Inventaire::produitPourCode($lu['ean']);

        return response()->json([
            'code' => $lu['ean'],
            'expiration' => $lu['expiration'],
            'lot' => $lu['lot'],
            'produit' => $produit ? $this->fiche($produit) : null,
        ], $produit ? 200 : 404);
    }

    /** Recherche par nom quand la boîte n'a pas de code lisible. */
    public function recherche(Request $request)
    {
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return [];
        }

        return Produit::where('label', 'like', "%{$q}%")->orWhere('barcode', $q)->orderBy('label')->limit(10)->get()
            ->map(fn ($p) => $this->fiche($p));
    }

    /** Produit inconnu (parapharmacie, boîte hors référentiel) : fiche minimale créée sur place. */
    public function creerProduit(Request $request)
    {
        $donnees = $request->validate([
            'barcode' => 'nullable|string|max:50|unique:produits,barcode',
            'label' => 'required|string|max:255',
            'prix_public' => 'required|numeric|min:0',
        ]);

        $produit = Produit::create($donnees + ['perissable' => true, 'generated' => false, 'unite' => 1]);

        return $this->fiche($produit);
    }

    public function ajouter(Request $request)
    {
        $donnees = $request->validate([
            'produit_id' => 'required|exists:produits,id',
            'qte' => 'required|integer|min:1|max:100000',
            'expiration' => 'nullable|string|max:20',
            'lot' => 'nullable|string|max:40',
            'prix' => 'nullable|numeric|min:0',
        ]);
        $expiration = Inventaire::lireDate($donnees['expiration'] ?? null);
        if (! empty($donnees['expiration']) && ! $expiration) {
            return response()->json(['message' => 'Date de péremption illisible (exemple : 08/27).'], 422);
        }

        $ligne = Inventaire::ajouter(Produit::findOrFail($donnees['produit_id']), (int) $donnees['qte'], $expiration,
            $donnees['lot'] ?? null, isset($donnees['prix']) ? (float) $donnees['prix'] : null);

        return ['ligne' => $this->ligne($ligne), 'stats' => $this->stats()];
    }

    /** Annule une ligne saisie par erreur, tant qu'aucune boîte n'en a été vendue. */
    public function supprimer(int $id)
    {
        $ligne = CommandeProduit::where('commande_id', Inventaire::commande()->id)->findOrFail($id);
        if ((int) $ligne->qte !== (int) $ligne->qte_achete) {
            return response()->json(['message' => 'Des boîtes de ce lot sont déjà sorties : corrigez par un ajustement.'], 422);
        }
        $ligne->delete();

        return ['stats' => $this->stats()];
    }

    public function modele()
    {
        return Excel::download(new InventaireModeleExport(), 'inventaire_modele.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate(['fichier' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        $import = new InventaireImport();
        Excel::import($import, $request->file('fichier'));

        return ['rapport' => $import->rapport, 'lignes' => $this->lignes(), 'stats' => $this->stats()];
    }

    private function fiche(Produit $p): array
    {
        $deja = CommandeProduit::where('commande_id', Inventaire::commande()->id)->where('produit_id', $p->id)->sum('qte_achete');

        return ['id' => $p->id, 'label' => $p->label, 'barcode' => $p->barcode, 'prix_public' => (float) $p->prix_public,
            'dosage' => $p->dosage, 'forme' => $p->forme, 'deja' => (int) $deja];
    }

    private function ligne(CommandeProduit $l): array
    {
        return ['id' => $l->id, 'produit' => $l->produit?->label, 'barcode' => $l->produit?->barcode, 'qte' => (int) $l->qte_achete,
            'lot' => $l->n_lot, 'expiration' => $l->expirationDate?->toDateString(), 'prix' => (float) $l->prix_vente,
            'heure' => $l->updated_at?->format('d/m H:i')];
    }

    private function lignes(): array
    {
        return CommandeProduit::with('produit')->where('commande_id', Inventaire::commande()->id)
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(50)->get()->map(fn ($l) => $this->ligne($l))->all();
    }

    private function stats(): array
    {
        $q = CommandeProduit::where('commande_id', Inventaire::commande()->id);

        return [
            'references' => (clone $q)->distinct('produit_id')->count('produit_id'),
            'boites' => (int) (clone $q)->sum('qte_achete'),
            'valeur' => round((float) (clone $q)->selectRaw('SUM(qte_achete * COALESCE(prix_vente, 0)) v')->value('v'), 2),
            'sans_date' => (clone $q)->whereNull('expirationDate')->count(),
            'perimes' => (clone $q)->where('expirationDate', '<', now()->toDateString())->count(),
            'bientot' => (clone $q)->whereBetween('expirationDate', [now()->toDateString(), now()->addDays(90)->toDateString()])->count(),
        ];
    }
}
