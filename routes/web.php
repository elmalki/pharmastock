<?php

use App\Http\Controllers\CategoryController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return redirect('dashboard');
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
       // 'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

// Démo depuis kmt-service.com : jeton vérifié par le service de codes, puis connexion au compte de démonstration.
Route::get('/demo/entrer', [\App\Http\Controllers\DemoController::class, 'entrer'])->middleware('throttle:30,1')->name('demo.entrer');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/decharge/{destockage}',[\App\Http\Controllers\DestockageController::class,'decharge'])->name('destockages.decharge');
    Route::get('commandes/search',function(){
        return Inertia::render('Commandes/Search',['fournisseurs'=>\App\Models\Fournisseur::all()]);
    })->name('commandes.search');
    Route::post('commandes/search',[\App\Http\Controllers\CommandeController::class,'search']);
    Route::get('/dashboard',[\App\Http\Controllers\DashboardController::class,'index'])->name('dashboard');
    Route::get('/securite', [\App\Http\Controllers\SecuriteController::class, 'index'])->name('securite.index');
    Route::resource('categories', CategoryController::class);
    Route::resource('fournisseurs', \App\Http\Controllers\FournisseurController::class);
    Route::resource('clients', \App\Http\Controllers\ClientController::class);
    Route::get('ventes/{vente}/pdf', [\App\Http\Controllers\VenteController::class, 'pdf'])->name('ventes.pdf');
    Route::get('ventes/{vente}/feuille-soins', [\App\Http\Controllers\TiersPayantController::class, 'feuille'])->name('ventes.feuille');
    Route::prefix('tiers-payant')->name('tiers-payant.')->controller(\App\Http\Controllers\TiersPayantController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('organismes/{organisme?}', 'enregistrerOrganisme')->name('organismes.enregistrer');
        Route::post('bordereaux', 'creerBordereau')->name('bordereaux.creer');
        Route::post('bordereaux/{bordereau}/envoyer', 'envoyerBordereau')->name('bordereaux.envoyer');
        Route::post('bordereaux/{bordereau}/payer', 'payerBordereau')->name('bordereaux.payer');
        Route::get('bordereaux/{bordereau}/pdf', 'pdfBordereau')->name('bordereaux.pdf');
        Route::post('dossiers/{dossier}/rejeter', 'rejeter')->name('dossiers.rejeter');
    });
    Route::resource('ventes', \App\Http\Controllers\VenteController::class);
    // Parapharmacie : produits d'ordonnances mixtes envoyés par la pharmacie (via Dwayno), à préparer pour le client.
    Route::get('preparations', fn () => Inertia::render('Preparations/Index'))->name('preparations');
    // Lfarmaçien Patients (suivi des patients, fidélité) : connexion unique, sans retaper le mot de passe.
    Route::get('patients', \App\Http\Controllers\PatientsController::class)->name('patients');
    Route::resource('produits', \App\Http\Controllers\ProduitController::class);
    Route::resource('commandes', \App\Http\Controllers\CommandeController::class);
    Route::get('destockages/pdf', [\App\Http\Controllers\DestockageController::class, 'yearPdf'])->name('destockages.pdf');
    Route::resource('destockages', \App\Http\Controllers\DestockageController::class);
    Route::resource('users', \App\Http\Controllers\UserController::class);
    Route::resource('roles', \App\Http\Controllers\RoleController::class);
    Route::resource('permissions', \App\Http\Controllers\PermissionController::class);
    // Inventaire initial (installation) : scan boîte par boîte ou import Excel.
    Route::prefix('inventaire')->name('inventaire.')->controller(\App\Http\Controllers\InventaireController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('scan', 'scan')->name('scan');
        Route::get('recherche', 'recherche')->name('recherche');
        Route::post('produit', 'creerProduit')->name('produit');
        Route::post('lignes', 'ajouter')->name('ajouter');
        Route::delete('lignes/{id}', 'supprimer')->whereNumber('id')->name('supprimer');
        Route::get('modele', 'modele')->name('modele');
        Route::post('import', 'import')->name('import');
    });
    Route::get('caisse', [\App\Http\Controllers\CaisseController::class, 'index'])->name('caisse.index');
    Route::post('caisse/vider', [\App\Http\Controllers\CaisseController::class, 'vider'])->name('caisse.vider');
    Route::get('export', [\App\Http\Controllers\ProduitController::class,'export']);
    Route::get('exportPerimes', [\App\Http\Controllers\ProduitController::class,'exportPerimes']);
    Route::get('stock', [\App\Http\Controllers\ProduitController::class,'stock']);
    Route::get('barcodes', [\App\Http\Controllers\ProduitController::class,'barcodes'])->name('produits.barcodes');
    Route::get('notifications',[\App\Http\Controllers\DashboardController::class,'notifications'])->name('notifications.index');
    Route::delete('notifications/all',[\App\Http\Controllers\DashboardController::class,'deleteAllNotifications'])->name('notifications.markasread');
    Route::get('markasread',[\App\Http\Controllers\DashboardController::class,'markAllAsRead'])->name('notifications.deleteAll');
    Route::delete('notifications/{notification_id}',[\App\Http\Controllers\DashboardController::class,'notificationDelete'])->name('notifications.delete');
    Route::get('peremption',function (){
        return Inertia::render('Produits/Peremption');
    })->name('produits.peremption');
    Route::get('perimes',[\App\Http\Controllers\ProduitController::class,'perimes'])->name('produits.perimes');
    Route::post('perimesPDF',[\App\Http\Controllers\ProduitController::class,'perimesPDF'])->name('produits.perimesPDF');
    Route::get('echeances',function (){
        return Inertia::render('Calendar');
    })->name('echeances');
    Route::get('test',function (){
        return Inertia::render('Test');
    });
    Route::get('activity',function (){
        return \Spatie\Activitylog\Models\Activity::causedBy(auth()->user())->get()->first()->causer()->name;
    });

});
