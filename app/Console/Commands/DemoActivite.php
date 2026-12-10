<?php

namespace App\Console\Commands;

use App\Models\CaisseMouvement;
use App\Models\Client;
use App\Models\Commande;
use App\Models\CommandeProduit;
use App\Models\Fournisseur;
use App\Models\MedicamentReference;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Données de démonstration : approvisionnements, ventes jour par jour, caisse.
 * Tout est marqué (bons « DEMO-… », ventes avec ordonnance = « DEMO ») et s'efface avec --supprimer.
 * Les ventes de démo ne prennent que des lots des approvisionnements de démo.
 */
class DemoActivite extends Command
{
    protected $signature = 'pharmastock:demo-activite {--jours=45 : période couverte, jusqu\'à aujourd\'hui} {--supprimer : efface les données de démo}';

    protected $description = 'Crée (ou efface) des achats et des ventes de démonstration';

    /** Médicaments courants ajoutés depuis le référentiel s'ils manquent. */
    private const COURANTS = [
        'DOLIPRANE', 'GLUCOPHAGE', 'AMOXIL', 'AUGMENTIN', 'SPASFON', 'SMECTA', 'VENTOLINE', 'ASPEGIC',
        'VOLTARENE', 'AMLOR', 'LASILIX', 'MOTILIUM', 'GAVISCON', 'ZYRTEC', 'DAFALGAN',
    ];

    public function handle(): int
    {
        if ($this->option('supprimer')) {
            return $this->supprimer();
        }
        if (Commande::where('n_bon', 'like', 'DEMO-%')->exists()) {
            $this->warn('Des données de démo existent déjà. Effacez-les d\'abord : --supprimer');

            return self::FAILURE;
        }

        mt_srand(2026);
        $jours = max(7, (int) $this->option('jours'));
        $debut = today()->subDays($jours);
        $users = User::orderBy('id')->get();
        Auth::login($users->first());

        $produits = $this->produits();
        $fournisseurs = Fournisseur::pluck('id')->all();
        $clientComptoir = Client::orderBy('id')->value('id');
        $clientsCredit = Client::where('id', '!=', $clientComptoir)->pluck('id')->all();

        DB::transaction(function () use ($jours, $debut, $users, $produits, $fournisseurs, $clientComptoir, $clientsCredit) {
            // 1. Approvisionnements : un gros au départ, puis un réassort par semaine.
            $lots = collect();
            $dates = [$debut->copy()];
            for ($d = 7; $d < $jours; $d += 7) {
                $dates[] = $debut->copy()->addDays($d);
            }
            foreach ($dates as $i => $date) {
                $choix = $i === 0 ? $produits : $produits->random(min(8, $produits->count()));
                $lots = $lots->merge($this->approvisionner($date, $choix, $fournisseurs, $i));
            }

            // Quelques lots qui périment bientôt, et un déjà périmé : les alertes du tableau de bord s'affichent.
            $lots->shuffle()->take(3)->values()->each(function ($l, $k) {
                DB::table('commande_produit')->where('id', $l->id)->update(['expirationDate' => today()->addDays([12, 25, -5][$k])->toDateString()]);
                $l->refresh();
            });

            // 2. Ventes, jour après jour, sur les lots déjà reçus (le plus proche de la péremption d'abord).
            $numero = $this->dernierNumero();
            $nbVentes = 0;
            for ($jour = $debut->copy(); $jour->lte(today()); $jour->addDay()) {
                $nb = $jour->isSunday() ? mt_rand(1, 3) : mt_rand(3, 7);
                for ($v = 0; $v < $nb; $v++) {
                    $disponibles = $lots->filter(fn ($l) => $l->qte > 0 && Carbon::parse($l->created_at)->lte($jour->copy()->endOfDay()));
                    if ($disponibles->isEmpty()) {
                        break;
                    }
                    $quand = $jour->copy()->setTime(mt_rand(8, 20), mt_rand(0, 59));
                    $this->vendre($quand, $disponibles, ++$numero, $users, $clientComptoir, $clientsCredit);
                    $nbVentes++;
                }
            }

            $this->info("{$lots->count()} lots reçus en ".count($dates)." approvisionnements, {$nbVentes} ventes sur {$jours} jours.");
        });

        return self::SUCCESS;
    }

    /** Produits du stock + médicaments courants pris dans le référentiel. */
    private function produits()
    {
        // Parapharmacie : seulement ses propres produits (aucun médicament).
        foreach (config('officine.type') === 'parapharmacie' ? [] : self::COURANTS as $nom) {
            $ref = MedicamentReference::whereNotNull('code_ean')->whereNotNull('ppv')->where('ppv', '>', 0)
                ->where('nom', 'like', $nom.'%')->orderBy('ppv')->first();
            $ref?->versProduit();
        }

        return Produit::whereNotNull('prix_public')->where('prix_public', '>', 0)->get();
    }

    private function approvisionner(Carbon $date, $produits, array $fournisseurs, int $rang)
    {
        $situation = ['Payé', 'En compte', 'Crédit'][$rang % 3];
        $commande = Commande::create([
            'n_bon' => sprintf('DEMO-%03d', $rang + 1),
            'n_facture' => sprintf('FG-%s-%03d', $date->format('ymd'), $rang + 1),
            'fournisseur_id' => $fournisseurs ? $fournisseurs[$rang % count($fournisseurs)] : null,
            'date' => $date->toDateString(),
            'dateEcheance' => $date->copy()->addDays(30)->toDateString(),
            'paiement' => $situation === 'Payé' ? 'Virement' : 'En compte',
            'situation' => $situation,
            'montantPaye' => 0,
        ]);
        $commande->forceFill(['created_at' => $date->copy()->setTime(9, 0), 'updated_at' => $date->copy()->setTime(9, 0)])->saveQuietly();

        $total = 0;
        $lots = collect();
        foreach ($produits as $p) {
            $qte = $rang === 0 ? mt_rand(20, 60) : mt_rand(10, 30);
            $prixVente = round((float) $p->prix_public, 2);
            $prixAchat = round($prixVente * 0.7, 2);   // marge indicative de l'officine
            $lot = CommandeProduit::create([
                'produit_id' => $p->id,
                'commande_id' => $commande->id,
                'n_lot' => strtoupper(substr(md5($p->id.'-'.$rang), 0, 6)),
                'tva' => 0,
                'qte' => $qte,
                'qte_achete' => $qte,
                'prix_achat' => $prixAchat,
                'prix_vente' => $prixVente,
                'expirationDate' => $date->copy()->addMonths(mt_rand(6, 30))->endOfMonth()->toDateString(),
            ]);
            // Modèle « Pivot » : on le recharge pour qu'il connaisse son id (sinon il ne peut pas être mis à jour).
            DB::table('commande_produit')->where('commande_id', $commande->id)->where('produit_id', $p->id)->update(['created_at' => $date->copy()->setTime(9, 0)]);
            $lot = CommandeProduit::where('commande_id', $commande->id)->where('produit_id', $p->id)->first();
            $total += $qte * $prixAchat;
            $lots->push($lot);
        }
        $commande->forceFill(['montantPaye' => $situation === 'Payé' ? round($total, 2) : ($situation === 'Crédit' ? round($total / 2, 2) : 0)])->saveQuietly();

        return $lots;
    }

    private function vendre(Carbon $quand, $disponibles, int $numero, $users, ?int $clientComptoir, array $clientsCredit): void
    {
        $user = $users[$numero % $users->count()];
        Auth::login($user);
        $tirage = mt_rand(1, 100);
        $paiement = $tirage <= 72 ? 'Éspèce' : ($tirage <= 88 ? 'TPE' : 'Crédit');
        $client = $paiement === 'Crédit' && $clientsCredit ? $clientsCredit[array_rand($clientsCredit)] : $clientComptoir;

        $lignes = [];
        $subtotal = 0;
        foreach ($disponibles->groupBy('produit_id')->random(min(mt_rand(1, 4), $disponibles->groupBy('produit_id')->count())) as $lotsProduit) {
            $lot = $lotsProduit->sortBy(fn ($l) => $l->expirationDate?->format('Y-m-d') ?? '9999-12-31')->first();   // FEFO
            $qte = min(mt_rand(1, 3), $lot->qte);
            $lignes[] = [$lot, $qte];
            $subtotal += $qte * (float) $lot->prix_vente;
        }
        $remise = mt_rand(1, 10) === 1 ? 5 : 0;
        $remiseMontant = round($subtotal * $remise / 100, 2);
        $total = round($subtotal - $remiseMontant, 2);
        $paye = $paiement === 'Crédit' ? round($total * [0, 0.5][mt_rand(0, 1)], 2) : $total;

        $vente = Vente::create([
            'n_facture' => $numero.'/'.$quand->year,
            'client_id' => $client,
            'user_id' => $user->id,
            'date' => $quand->toDateString(),
            'dateEcheance' => $paiement === 'Crédit' ? $quand->copy()->addDays(30)->toDateString() : null,
            'paiement' => $paiement,
            'subtotal' => round($subtotal, 2),
            'remise' => $remise,
            'remise_amount' => $remiseMontant,
            'montantPaye' => $paye,
            'reste' => round($total - $paye, 2),
            'statut' => $paye >= $total ? 'payé' : 'partiel',
            'ordonnance' => 'DEMO',
        ]);
        $vente->forceFill(['created_at' => $quand, 'updated_at' => $quand])->saveQuietly();

        foreach ($lignes as [$lot, $qte]) {
            $vente->produits()->attach($lot->produit_id, [
                'lot_id' => $lot->id, 'remise' => 0, 'qte' => $qte, 'prix' => $lot->prix_vente,
                'prix_achat' => $lot->prix_achat, 'tva' => 0, 'created_at' => $quand, 'updated_at' => $quand,
            ]);
            $lot->decrement('qte', $qte);
        }

        if ($paiement === 'Éspèce' && $paye > 0) {
            $m = CaisseMouvement::create(['type' => 'entree', 'montant' => $paye, 'motif' => "Vente #{$vente->n_facture}", 'vente_id' => $vente->id, 'user_id' => $user->id]);
            $m->forceFill(['created_at' => $quand, 'updated_at' => $quand])->saveQuietly();
        }
    }

    private function dernierNumero(): int
    {
        $annee = now()->year;

        return (int) Vente::withTrashed()->where('n_facture', 'like', "%/$annee")
            ->get('n_facture')->map(fn ($v) => (int) explode('/', $v->n_facture)[0])->max();
    }

    private function supprimer(): int
    {
        DB::transaction(function () {
            $ventes = Vente::withTrashed()->where('ordonnance', 'DEMO')->pluck('id');
            CaisseMouvement::withTrashed()->whereIn('vente_id', $ventes)->forceDelete();
            DB::table('vente_produit')->whereIn('vente_id', $ventes)->delete();
            Vente::withTrashed()->whereIn('id', $ventes)->forceDelete();

            $commandes = Commande::withTrashed()->where('n_bon', 'like', 'DEMO-%')->pluck('id');
            CommandeProduit::whereIn('commande_id', $commandes)->delete();   // l'historique des mouvements suit (cascade)
            Commande::withTrashed()->whereIn('id', $commandes)->forceDelete();

            $this->info("{$ventes->count()} ventes et {$commandes->count()} approvisionnements de démo effacés.");
        });

        return self::SUCCESS;
    }
}
