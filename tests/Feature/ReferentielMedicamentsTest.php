<?php

use App\Models\CommandeProduit;
use App\Models\MedicamentReference;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->ref = MedicamentReference::create([
        'code_ean' => '6118000080633', 'nom' => 'GLUCOPHAGE 850', 'dci' => 'METFORMINE', 'dosage' => '850 MG',
        'forme' => 'COMPRIME PELLICULE', 'presentation' => '1 BOITE 30 COMPRIME', 'unites_boite' => 30, 'ppv' => 27.30,
    ]);
});

it('cherche dans le référentiel par nom, DCI ou code-barres', function () {
    $this->actingAs($this->user)->getJson('/api/referentiel?q=gluco')->assertOk()->assertJsonPath('0.nom', 'GLUCOPHAGE 850');
    $this->actingAs($this->user)->getJson('/api/referentiel?q=metfor')->assertJsonPath('0.code_ean', '6118000080633');
    $this->actingAs($this->user)->getJson('/api/referentiel?q=6118000080633')->assertJsonCount(1);
    $this->actingAs($this->user)->getJson('/api/referentiel?q=g')->assertJsonCount(0);
});

it('crée la fiche produit depuis le référentiel, une seule fois par code-barres', function () {
    $this->actingAs($this->user)->postJson("/api/referentiel/{$this->ref->id}/produit")
        ->assertOk()->assertJsonPath('barcode', '6118000080633')->assertJsonPath('label', 'GLUCOPHAGE 850');
    $this->actingAs($this->user)->postJson("/api/referentiel/{$this->ref->id}/produit")->assertOk();

    expect(Produit::where('barcode', '6118000080633')->count())->toBe(1)
        ->and(Produit::first())->dci->toBe('METFORMINE')->unite->toBe('30');
});

it('refuse le référentiel sans connexion', function () {
    $this->getJson('/api/referentiel?q=gluco')->assertUnauthorized();
});

it('donne les lots du plus proche de la péremption au plus lointain', function () {
    $produit = $this->ref->versProduit();
    $commande = DB::table('commandes')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
    foreach (['2027-06-01', '2026-12-31', null] as $i => $date) {
        CommandeProduit::create(['produit_id' => $produit->id, 'commande_id' => $commande, 'n_lot' => "L$i", 'qte' => 5, 'qte_achete' => 5, 'prix_achat' => 10, 'prix_vente' => 20, 'tva' => 0, 'expirationDate' => $date]);
    }

    $lots = $this->actingAs($this->user)->postJson('/api/getLots', ['id' => $produit->id])->json();
    expect(array_column($lots, 'n_lot'))->toBe(['L1', 'L0', 'L2']);
});

it('importe le référentiel CNOPS sans doublon', function () {
    $this->artisan('pharmastock:importer-medicaments')->assertSuccessful();
    $nb = MedicamentReference::count();
    expect($nb)->toBeGreaterThan(5800);
    $this->artisan('pharmastock:importer-medicaments')->assertSuccessful();
    expect(MedicamentReference::count())->toBe($nb);
    $this->artisan('pharmastock:importer-medicaments --si-vide')->assertSuccessful();
});
