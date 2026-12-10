<?php

use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;

beforeEach(function () {
    config(['officine.type' => 'parapharmacie']);
});

it('prépare une installation parapharmacie : comptes, rayons et produits sans médicament', function () {
    $this->seed(\Database\Seeders\ParapharmacieSeeder::class);
    $this->seed(\Database\Seeders\ParapharmacieSeeder::class); // relançable sans doublon

    expect(User::count())->toBe(3)
        ->and(Produit::count())->toBe(18)
        ->and(Produit::whereNotNull('dci')->count())->toBe(0)
        ->and(Produit::where('duree_usage_jours', '>=', 5)->count())->toBe(18);
});

it('crée une activité de démonstration avec les seuls produits de la parapharmacie', function () {
    $this->seed(\Database\Seeders\ParapharmacieSeeder::class);
    \App\Models\MedicamentReference::create(['code_ean' => '6118000080633', 'nom' => 'DOLIPRANE 1000', 'ppv' => 15]);

    $this->artisan('pharmastock:demo-activite --jours=10')->assertSuccessful();

    expect(Vente::count())->toBeGreaterThan(10)->and(Produit::count())->toBe(18);
});

it('partage le type d\'installation avec les écrans', function () {
    $this->seed(\Database\Seeders\ParapharmacieSeeder::class);
    $this->actingAs(User::first())->get(route('preparations'))
        ->assertOk()->assertInertia(fn ($p) => $p->component('Preparations/Index')->where('officine.para', true));
});
