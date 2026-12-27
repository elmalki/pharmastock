<?php

use App\Models\CommandeProduit;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['officine.type' => 'pharmacie', 'officine.dwayno.url' => 'https://dwayno.test', 'officine.dwayno.cle' => 'dwpv_test']);
    $this->user = User::factory()->create();
    $this->produit = Produit::create(['label' => 'Crème hydratante 200 ml', 'barcode' => '3401360000001', 'duree_usage_jours' => 30, 'prix_public' => 100]);
    $commande = DB::table('commandes')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
    $this->lot = CommandeProduit::create(['produit_id' => $this->produit->id, 'commande_id' => $commande, 'n_lot' => 'L1', 'qte' => 10, 'qte_achete' => 10, 'prix_achat' => 60, 'prix_vente' => 100, 'tva' => 20]);
    $this->vente = fn (array $plus = []) => array_merge([
        'n_facture' => '1/2026', 'date' => today()->toDateString(), 'paiement' => 'Éspèce', 'montantPaye' => 200, 'remise' => 0,
        'produits' => [['id' => $this->produit->id, 'label' => $this->produit->label, 'lots' => [
            ['n_lot' => 'L1', 'commande_id' => $this->lot->commande_id, 'sortie' => 2, 'prix_vente' => 100, 'tva' => 20],
        ]]],
        'dwayno_client_id' => 7, 'dwayno_client' => 'Salma B.',
    ], $plus);
});

it('envoie la vente de la pharmacie au relevé mutuelle, sans points', function () {
    Http::fake(['dwayno.test/api/caisse/v1/ventes' => Http::response(['enregistre' => true], 201)]);

    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)())->assertSessionHasNoErrors();

    $vente = Vente::sole();
    expect($vente->dwayno_client_id)->toBe(7)->and($vente->dwayno_envoye_le)->not->toBeNull();
    Http::assertSent(fn (Request $r) => $r->url() === 'https://dwayno.test/api/caisse/v1/ventes'
        && $r->hasHeader('Authorization', 'Bearer dwpv_test')
        && $r['reference'] === '1/2026' && (float) $r['montant_dh'] === 200.0
        && $r['lignes'][0]['nom'] === 'Crème hydratante 200 ml' && ! isset($r['lignes'][0]['duree_jours']));
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/achats'));
});

it('fait la vente même si Dwayno ne répond pas, et la renvoie plus tard', function () {
    $enPanne = true;
    Http::fake(function () use (&$enPanne) {
        if ($enPanne) {
            throw new ConnectionException('injoignable');
        }

        return Http::response(['enregistre' => true], 201);
    });
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)())->assertSessionHasNoErrors();
    expect(Vente::sole()->dwayno_envoye_le)->toBeNull()->and(DB::table('commande_produit')->where('n_lot', 'L1')->value('qte'))->toBe(8);

    $enPanne = false;
    $this->artisan('pharmastock:dwayno-envoyer')->assertSuccessful();
    expect(Vente::sole()->dwayno_envoye_le)->not->toBeNull();
});

it('refuse un bon de fidélité à la pharmacie', function () {
    Http::fake();
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)(['bon_code' => 'DW-AAAA-BBBB']))->assertSessionHasErrors('error');
    expect(Vente::count())->toBe(0);
});

it('à la parapharmacie : applique le bon une seule fois et envoie l\'achat pour les points', function () {
    config(['officine.type' => 'parapharmacie']);
    Http::fake([
        'dwayno.test/api/caisse/v1/bons/DW-AAAA-BBBB' => Http::response(['bon' => ['code' => 'DW-AAAA-BBBB', 'valeur_dh' => 20, 'etat' => 'valide']]),
        'dwayno.test/api/caisse/v1/bons/DW-AAAA-BBBB/utiliser' => Http::response(['bon' => ['etat' => 'utilise']]),
        'dwayno.test/api/caisse/v1/achats' => Http::response(['points' => 18, 'solde' => 18], 201),
    ]);

    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)(['bon_code' => 'DW-AAAA-BBBB', 'montantPaye' => 180]))->assertSessionHasNoErrors();

    $vente = Vente::sole();
    expect((float) $vente->bon_montant)->toBe(20.0)->and((float) $vente->total)->toBe(180.0)->and($vente->bon_code)->toBe('DW-AAAA-BBBB');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/achats') && (float) $r['montant_dh'] === 180.0 && $r['lignes'][0]['duree_jours'] === 30);
});

it('à la parapharmacie : un bon déjà utilisé bloque la vente', function () {
    config(['officine.type' => 'parapharmacie']);
    Http::fake(['dwayno.test/api/caisse/v1/bons/*' => Http::response(['bon' => ['code' => 'DW-AAAA-BBBB', 'valeur_dh' => 20, 'etat' => 'utilise']])]);

    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)(['bon_code' => 'DW-AAAA-BBBB']))->assertSessionHasErrors('error');
    expect(Vente::count())->toBe(0)->and(DB::table('commande_produit')->where('n_lot', 'L1')->value('qte'))->toBe(10);
});

it('relaie la recherche du client vers Dwayno', function () {
    Http::fake(['dwayno.test/api/caisse/v1/client*' => Http::response(['id' => 7, 'prenom' => 'Salma', 'allergies' => ['Pénicilline']])]);

    $this->actingAs($this->user)->getJson('/api/dwayno/client?code=0612345678')->assertOk()->assertJsonPath('allergies.0', 'Pénicilline');
    auth()->guard('web')->logout();
    $this->getJson('/api/dwayno/client?code=0612345678')->assertUnauthorized();
});

it('ouvre Lfarmaçien Patients avec une connexion unique', function () {
    Http::fake(['dwayno.test/api/caisse/v1/connexion' => Http::response(['url' => 'https://dwayno.test/sso/'.str_repeat('a', 48)])]);

    $this->actingAs($this->user)->get(route('patients'))->assertRedirect('https://dwayno.test/sso/'.str_repeat('a', 48));
    Http::assertSent(fn (Request $r) => $r->url() === 'https://dwayno.test/api/caisse/v1/connexion'
        && $r['email'] === $this->user->email && $r['role'] === 'assistant' && $r['retour'] === route('dashboard'));
});

it("explique quand Lfarmaçien Patients refuse ou n'est pas relié", function () {
    Http::fake(['dwayno.test/api/caisse/v1/connexion' => Http::response(['message' => 'Cet email est déjà utilisé'], 409)]);
    $this->actingAs($this->user)->get(route('patients'))->assertOk()
        ->assertInertia(fn ($p) => $p->component('Patients/Erreur')->where('message', 'Cet email est déjà utilisé'));

    config(['officine.dwayno.cle' => null]);
    $this->actingAs($this->user)->get(route('patients'))->assertOk()
        ->assertInertia(fn ($p) => $p->component('Patients/Erreur'));
});
