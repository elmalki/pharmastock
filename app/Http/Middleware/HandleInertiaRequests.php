<?php

namespace App\Http\Middleware;

use App\Enums\ModePaiement;
use App\Enums\SituationCommande;
use App\Enums\StatutVente;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'notifications'=>fn()=>auth()->user()?->unreadNotifications,
            'permissions'=>fn()=>auth()->user()?->getPermissionsViaRoles()->pluck('name')->toArray(),
            'roles'=>fn()=>auth()->user()?->getRoleNames(),
            // Type d'installation (pharmacie ou parapharmacie) et liaison Dwayno.
            'officine' => [
                'type' => config('officine.type'),
                'para' => config('officine.type') === 'parapharmacie',
                'dwayno' => app(\App\Services\Dwayno::class)->actif(),
                'marge' => config('officine.marge_defaut'),
                'tva' => config('officine.tva_defaut'),
            ],
            'enums' => [
                'modes_paiement' => ModePaiement::values(),
                'statuts_vente' => StatutVente::values(),
                'situations_commande' => SituationCommande::values(),
            ],
        ]);
    }
}
