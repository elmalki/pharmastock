<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CommandeProduit;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Http\Request;
use App\Models\JournalSecurite;
use App\Support\Securite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** API de l'application du chef (APK) : connexion par jeton Sanctum, tableau de bord, fil d'alertes. */
class ChefController extends Controller
{
    public function connexion(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'appareil' => 'nullable|string|max:80',
            'code' => 'nullable|string|max:40',
        ]);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            JournalSecurite::noter('app_chef_echec', ['email' => mb_substr($data['email'], 0, 120)], $user?->id);
            throw ValidationException::withMessages(['email' => 'Email ou mot de passe incorrect.']);
        }
        if (! $user->hasAnyRole(config('chef.roles'))) {
            throw ValidationException::withMessages(['email' => 'Ce compte n\'a pas accès à l\'application du chef.']);
        }
        // Double authentification : code à 6 chiffres (ou code de récupération) si elle est activée ;
        // obligatoire pour les comptes du chef quand la règle est active.
        if ($user->two_factor_confirmed_at) {
            if (blank($data['code'] ?? null)) {
                throw ValidationException::withMessages(['code' => 'Entrez le code à 6 chiffres de votre application d\'authentification.']);
            }
            if (! Securite::verifierCode($user, $data['code'])) {
                JournalSecurite::noter('double_auth_echec', ['app' => 'chef'], $user->id);
                throw ValidationException::withMessages(['code' => 'Code de double authentification incorrect.']);
            }
        } elseif (Securite::doubleAuthExigee($user)) {
            throw ValidationException::withMessages(['email' => 'Activez d\'abord la double authentification dans votre profil, sur le site de la pharmacie.']);
        }
        JournalSecurite::noter('app_chef', ['appareil' => $data['appareil'] ?? null], $user->id);

        return response()->json([
            'jeton' => $user->createToken('chef:'.($data['appareil'] ?? 'telephone'), ['chef'])->plainTextToken,
            'utilisateur' => $user->name,
            'officine' => config('app.name'),
            'type' => config('officine.type'),
        ]);
    }

    public function deconnexion(Request $request)
    {
        if ($jeton = $request->input('jeton_fcm')) {
            DB::table('chef_appareils')->where('jeton_fcm', $jeton)->delete();
        }
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    public function appareil(Request $request)
    {
        $data = $request->validate([
            'jeton_fcm' => 'required|string|max:512',
            'plateforme' => 'nullable|in:android,ios',
        ]);
        DB::table('chef_appareils')->updateOrInsert(
            ['jeton_fcm' => $data['jeton_fcm']],
            ['user_id' => $request->user()->id, 'plateforme' => $data['plateforme'] ?? 'android', 'updated_at' => now(), 'created_at' => now()]
        );

        return response()->json(['ok' => true]);
    }

    public function alertes(Request $request)
    {
        $apres = (int) $request->query('apres', 0);
        $q = DB::table('chef_alertes')->orderByDesc('id')->limit(50);
        if ($apres > 0) {
            $q->where('id', '>', $apres);
        }

        return response()->json(['alertes' => $q->get()->map(fn ($a) => [
            'id' => $a->id, 'type' => $a->type, 'titre' => $a->titre, 'corps' => $a->corps,
            'montant' => $a->montant !== null ? (float) $a->montant : null, 'date' => $a->created_at,
        ])]);
    }

    public function tableau()
    {
        $ca = 'COALESCE(SUM(COALESCE(subtotal, 0) - COALESCE(remise_amount, 0)), 0)';
        $benef = fn ($debut, $fin) => (float) DB::table('vente_produit')
            ->join('ventes', 'vente_produit.vente_id', '=', 'ventes.id')
            ->whereBetween('ventes.date', [$debut, $fin])->whereNull('ventes.deleted_at')
            ->selectRaw('COALESCE(SUM((vente_produit.prix - vente_produit.prix_achat) * vente_produit.qte), 0) as v')->value('v');

        $jour = [today()->startOfDay(), today()->endOfDay()];
        $hier = [today()->subDay()->startOfDay(), today()->subDay()->endOfDay()];
        $mois = [now()->startOfMonth(), now()->endOfMonth()];

        $caJour = (float) Vente::whereBetween('date', $jour)->selectRaw("$ca as v")->value('v');
        $caHier = (float) Vente::whereBetween('date', $hier)->selectRaw("$ca as v")->value('v');

        $semaine = Vente::where('date', '>=', today()->subDays(6))
            ->selectRaw("DATE(date) as d, $ca as v")->groupByRaw('DATE(date)')->pluck('v', 'd');
        $jours = collect(range(6, 0))->map(function ($i) use ($semaine) {
            $d = today()->subDays($i);

            return ['jour' => $d->format('Y-m-d'), 'ca' => (float) ($semaine[$d->format('Y-m-d')] ?? 0)];
        });

        $stock = '(SELECT COALESCE(SUM(qte), 0) FROM commande_produit WHERE commande_produit.produit_id = produits.id)';
        $avecSeuil = fn () => DB::table('produits')->whereNull('deleted_at')->whereNotNull('limit_command')->where('limit_command', '>', 0);
        $lots = fn () => CommandeProduit::whereNotNull('expirationDate')->where('qte', '>', 0);

        $dettes = (float) DB::table('commandes')
            ->joinSub(DB::table('commande_produit')->selectRaw('commande_id, SUM(prix_achat * qte_achete) as t')->groupBy('commande_id'), 'x', 'x.commande_id', '=', 'commandes.id')
            ->whereNull('commandes.deleted_at')->whereRaw('x.t > commandes.montantPaye')
            ->selectRaw('COALESCE(SUM(x.t - commandes.montantPaye), 0) as v')->value('v');

        return response()->json([
            'officine' => config('app.name'),
            'maj' => now()->toIso8601String(),
            'jour' => [
                'ventes' => Vente::whereBetween('date', $jour)->count(),
                'ca' => $caJour,
                'encaisse' => (float) Vente::whereBetween('date', $jour)->sum('montantPaye'),
                'benefice' => $benef(...$jour),
                'ca_hier' => $caHier,
            ],
            'mois' => [
                'ventes' => Vente::whereBetween('date', $mois)->count(),
                'ca' => (float) Vente::whereBetween('date', $mois)->selectRaw("$ca as v")->value('v'),
                'benefice' => $benef(...$mois),
            ],
            'semaine' => $jours,
            'stock' => [
                'rupture' => $avecSeuil()->whereRaw("$stock = 0")->count(),
                'critique' => $avecSeuil()->whereRaw("$stock > 0")->whereRaw("$stock < produits.limit_command")->count(),
                'perimes' => $lots()->where('expirationDate', '<', now())->count(),
                'bientot' => $lots()->whereBetween('expirationDate', [now(), now()->addDays(30)])->count(),
                'a_commander' => $avecSeuil()->whereRaw("$stock < produits.limit_command")
                    ->orderByRaw($stock)->limit(8)->get(['label'])->pluck('label'),
            ],
            'top' => DB::table('vente_produit')
                ->join('produits', 'vente_produit.produit_id', '=', 'produits.id')
                ->join('ventes', 'vente_produit.vente_id', '=', 'ventes.id')
                ->whereBetween('ventes.date', $jour)->whereNull('ventes.deleted_at')
                ->groupBy('produits.id', 'produits.label')
                ->selectRaw('produits.label as nom, SUM(vente_produit.qte) as qte, SUM(vente_produit.prix * vente_produit.qte) as montant')
                ->orderByDesc('montant')->limit(5)->get()
                ->map(fn ($p) => ['nom' => $p->nom, 'qte' => (int) $p->qte, 'montant' => (float) $p->montant]),
            'credits' => [
                'clients' => (float) Vente::where('reste', '>', 0)->sum('reste'),
                'fournisseurs' => $dettes,
            ],
            'push' => \App\Services\NotifChef::compte() !== null,
        ]);
    }
}
