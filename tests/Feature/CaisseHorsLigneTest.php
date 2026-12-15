<?php

use App\Models\CommandeProduit;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->produit = Produit::create(['label' => 'Doliprane 1000mg', 'barcode' => '6111000000014', 'prix_public' => 25]);
    $commande = DB::table('commandes')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
    $this->lot = CommandeProduit::create(['produit_id' => $this->produit->id, 'commande_id' => $commande, 'n_lot' => 'L1', 'qte' => 10, 'qte_achete' => 10, 'prix_achat' => 15, 'prix_vente' => 25, 'tva' => 7]);
    $this->vente = fn (array $plus = []) => array_merge([
        'n_facture' => '1/' . now()->year, 'date' => today()->toDateString(), 'paiement' => 'Éspèce', 'montantPaye' => 50, 'remise' => 0,
        'produits' => [['id' => $this->produit->id, 'label' => $this->produit->label, 'lots' => [
            ['n_lot' => 'L1', 'commande_id' => $this->lot->commande_id, 'sortie' => 2, 'prix_vente' => 25, 'tva' => 7],
        ]]],
    ], $plus);
});

it("n'enregistre qu'une fois une vente renvoyée par la caisse hors ligne", function () {
    $donnees = ($this->vente)(['cle_locale' => 'cle-1']);
    $this->actingAs($this->user)->postJson(route('ventes.store'), $donnees)->assertOk()->assertJson(['ok' => true]);
    $this->actingAs($this->user)->postJson(route('ventes.store'), $donnees)->assertOk()->assertJson(['deja' => true]);

    expect(Vente::count())->toBe(1)
        ->and(Vente::sole()->cle_locale)->toBe('cle-1')
        ->and(DB::table('commande_produit')->where('n_lot', 'L1')->value('qte'))->toBe(8);
});

it('donne le prochain numéro libre quand le numéro de facture est déjà pris', function () {
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)())->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)())->assertSessionHasNoErrors();

    expect(Vente::orderBy('id')->pluck('n_facture')->all())->toBe(['1/' . now()->year, '2/' . now()->year]);
});

it('donne les lots en stock et répond au ping pour la caisse hors ligne', function () {
    $this->actingAs($this->user)->getJson('/api/ping')->assertOk();
    $this->actingAs($this->user)->getJson('/api/lots-stock')->assertOk()
        ->assertJsonPath($this->produit->id . '.0.n_lot', 'L1');
});

it("garde les erreurs en JSON pour l'application et la caisse", function () {
    $this->actingAs($this->user)->getJson('/api/route-inconnue')->assertNotFound()->assertHeader('content-type', 'application/json');
});
