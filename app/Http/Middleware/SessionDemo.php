<?php

namespace App\Http\Middleware;

use App\Services\DemoKmt;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sessions ouvertes par un code démo de kmt-service.com (session « demo_jeton ») :
 * - fin de la démo quand le jeton expire ;
 * - le compte partagé reste intact (mot de passe, profil, utilisateurs et rôles en lecture seule) ;
 * - journal d'activité : pages vues et actions (chemin, nom de route, verbe, résultat), envoyé par lots après la réponse.
 *   Jamais le contenu des formulaires ni de données personnelles. Rien n'est journalisé hors des sessions démo.
 */
class SessionDemo
{
    private const PROTEGEES = [
        'user-password.update', 'user-profile-information.update', 'current-user.destroy', 'current-user-photo.destroy',
        'other-browser-sessions.destroy', 'two-factor.*', 'api-tokens.*', 'users.*', 'roles.*', 'permissions.*',
    ];

    private const TITRES = [
        'dashboard' => 'Tableau de bord', 'produits.index' => 'Stock', 'produits.show' => 'Fiche produit', 'ventes.index' => 'Ventes',
        'ventes.create' => 'Nouvelle vente', 'commandes.index' => 'Approvisionnements', 'commandes.create' => 'Nouvel approvisionnement',
        'caisse.index' => 'Caisse', 'clients.index' => 'Clients', 'fournisseurs.index' => 'Fournisseurs', 'categories.index' => 'Catégories',
        'destockages.index' => 'Destockages', 'inventaire.index' => 'Inventaire initial', 'produits.perimes' => 'Périmés',
        'peremption' => 'Péremptions', 'echeances' => 'Échéances', 'preparations' => 'Préparations', 'notifications.index' => 'Notifications',
    ];

    public function __construct(private DemoKmt $demo)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $jeton = $request->hasSession() ? $request->session()->get('demo_jeton') : null;
        if (! $jeton) {
            return $next($request);
        }

        $expire = $request->session()->get('demo_expire');
        if ($expire && now()->greaterThan(Carbon::parse($expire))) {
            $this->envoyerApres($jeton, $request->session()->get('demo_file', []));
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->header('X-Inertia') ? Inertia::location(config('demo.retour')) : redirect()->away(config('demo.retour'));
        }

        if (! $request->isMethodSafe() && $request->routeIs(...self::PROTEGEES)) {
            $this->noter($request, $jeton, $this->action($request, 403));
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => 'Désactivé dans la démo.'], 403);
            }

            return back()->with('message', 'Désactivé dans la démo : le compte de démonstration est partagé.');
        }

        $fileAvant = $request->session()->get('demo_file', []);
        $response = $next($request);
        $evenement = $this->evenement($request, $response);

        // Déconnexion : la session est déjà effacée, on envoie tout de suite ce qui restait.
        if (! $request->session()->has('demo_jeton')) {
            $this->envoyerApres($jeton, array_merge($fileAvant, $evenement ? [$evenement] : []));

            return $response;
        }
        if ($evenement) {
            $this->noter($request, $jeton, $evenement);
        }

        return $response;
    }

    private function noter(Request $request, string $jeton, array $evenement): void
    {
        $file = $request->session()->get('demo_file', []);
        $file[] = $evenement;
        $premier = Carbon::parse($file[0]['t']);
        if (count($file) >= 20 || $premier->diffInSeconds(now()) >= 60) {
            $this->envoyerApres($jeton, $file);
            $file = [];
        }
        $request->session()->put('demo_file', $file);
    }

    private function evenement(Request $request, Response $response): ?array
    {
        if ($request->is('api/*') || $request->routeIs('demo.*')) {
            return null;
        }
        if ($request->isMethod('GET')) {
            $page = $response->getStatusCode() === 200 && ($request->header('X-Inertia') || ! $request->expectsJson());

            return $page ? ['t' => now()->toIso8601String(), 'type' => 'page', 'chemin' => '/'.ltrim($request->path(), '/'),
                'titre' => $this->titre($request)] : null;
        }

        return $request->isMethodSafe() ? null : $this->action($request, $response->getStatusCode());
    }

    private function action(Request $request, int $statut): array
    {
        $resultat = $statut < 400 ? 'réussi' : "refusé ({$statut})";

        return ['t' => now()->toIso8601String(), 'type' => 'action', 'chemin' => '/'.ltrim($request->path(), '/'),
            'titre' => $request->route()?->getName() ?? '', 'detail' => $request->method().' '.$resultat];
    }

    private function titre(Request $request): string
    {
        $nom = $request->route()?->getName();

        return self::TITRES[$nom] ?? ($nom ?: '/'.$request->path());
    }

    private function envoyerApres(string $jeton, array $evenements): void
    {
        if ($evenements) {
            app()->terminating(fn () => $this->demo->envoyer($jeton, $evenements));
        }
    }
}
