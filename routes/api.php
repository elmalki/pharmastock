<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Application du chef (APK) : jeton Sanctum, pas de session.
Route::prefix('chef')->name('chef.')->group(function () {
    Route::post('connexion', [\App\Http\Controllers\Api\ChefController::class, 'connexion'])->middleware('throttle:10,1')->name('connexion');
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::get('tableau', [\App\Http\Controllers\Api\ChefController::class, 'tableau'])->name('tableau');
        Route::get('alertes', [\App\Http\Controllers\Api\ChefController::class, 'alertes'])->name('alertes');
        Route::post('appareil', [\App\Http\Controllers\Api\ChefController::class, 'appareil'])->name('appareil');
        Route::post('deconnexion', [\App\Http\Controllers\Api\ChefController::class, 'deconnexion'])->name('deconnexion');
    });
});

Route::middleware('web', 'auth')->group(function () {
    Route::get('produits', function () {
        return \App\Models\Produit::all();
    });
    Route::post('peremption', function () {
        return \App\Models\CommandeProduit::with('produit')
            ->where('qte', '>', 0)
            ->whereBetween('expirationDate', [request()->start, request()->end])
            ->get();
    });
    Route::post('commandes', function () {
        return \App\Models\Commande::with('fournisseur')
            ->whereBetween('dateEcheance', [request()->start, request()->end])->get();
    });
    Route::get('fournisseurs', function () {
        return \App\Models\Fournisseur::all();
    });
    Route::get('clients', function () {
        return \App\Models\Client::all();
    });
    // Caisse hors ligne : savoir si le serveur répond, et garder une copie de tous les lots en stock sur l'appareil.
    Route::get('ping', fn () => response()->json(['ok' => true]));
    Route::get('organismes', [\App\Http\Controllers\TiersPayantController::class, 'organismes']);
    Route::post('tiers-payant/calcul', [\App\Http\Controllers\TiersPayantController::class, 'calcul']);
    Route::get('lots-stock', function () {
        return \App\Models\CommandeProduit::where('qte', '>', 0)
            ->orderByRaw('expirationDate IS NULL')->orderBy('expirationDate')->orderBy('id')
            ->get()->groupBy('produit_id');
    });
    // Lots en stock, du plus proche de la péremption au plus lointain (FEFO) : la vente sort d'abord ce qui périme.
    Route::post('getLots', function () {
        return \App\Models\CommandeProduit::where('qte', '>', 0)
            ->where('produit_id', request()->id)
            ->orderByRaw('expirationDate IS NULL')
            ->orderBy('expirationDate')
            ->orderBy('id')
            ->get();
    });
    // Référentiel public des médicaments : recherche par nom, DCI ou code-barres, et création de la fiche produit.
    Route::get('referentiel', function () {
        $q = trim((string) request('q', ''));

        return mb_strlen($q) < 2 ? [] : \App\Models\MedicamentReference::recherche($q)->limit(12)->get();
    });
    Route::post('referentiel/{reference}/produit', function (\App\Models\MedicamentReference $reference) {
        return $reference->versProduit()->fresh();
    });
    // Liaison Dwayno : la caisse reconnaît le client (carte QR / code-barres ou téléphone). Voir App\Services\Dwayno.
    Route::prefix('dwayno')->group(function () {
        $relais = fn (string $methode, string $chemin, array $donnees = []) => (function () use ($methode, $chemin, $donnees) {
            [$code, $json] = app(\App\Services\Dwayno::class)->appel($methode, $chemin, $donnees);

            return response()->json($json, $code ?: 503);
        })();

        Route::get('client', fn () => $relais('get', 'client', ['code' => (string) request('code')]));
        Route::post('bons', fn () => $relais('post', 'bons', ['client_id' => (int) request('client_id')]));
        Route::get('bons/{code}', fn (string $code) => $relais('get', 'bons/'.rawurlencode($code)));
        Route::get('preparations', fn () => $relais('get', 'preparations'));
        Route::post('preparations/{id}', fn (int $id) => $relais('post', "preparations/{$id}", ['etape' => (string) request('etape')]))->whereNumber('id');
    });
    Route::post('lastLot', function () {
        return \App\Models\CommandeProduit::where('produit_id', request()->id)
            ->latest('id')
            ->first(['prix_achat', 'prix_vente', 'tva']);
    });
});
