<?php

use App\Models\Bordereau;
use App\Models\CommandeProduit;
use App\Models\MedicamentReference;
use App\Models\Organisme;
use App\Models\PriseEnCharge;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
    \Spatie\Permission\Models\Role::create(['name' => 'Pharmacien', 'guard_name' => 'sanctum']);
    $this->user->assignRole('Pharmacien');
    // Remboursable à 70 % au référentiel, base de remboursement 20 DH pour un prix vendu de 25 DH.
    MedicamentReference::create(['code_ean' => '6111000000014', 'nom' => 'DOLIPRANE 1000', 'ppv' => 25, 'ph' => 15, 'prix_br' => 20, 'taux_remboursement' => 70]);
    $this->produit = Produit::create(['label' => 'Doliprane 1000mg', 'barcode' => '6111000000014', 'prix_public' => 25]);
    $this->para = Produit::create(['label' => 'Crème solaire', 'barcode' => '3000000000001', 'prix_public' => 100]);
    $commande = DB::table('commandes')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
    $this->lot = CommandeProduit::create(['produit_id' => $this->produit->id, 'commande_id' => $commande, 'n_lot' => 'L1', 'qte' => 10, 'qte_achete' => 10, 'prix_achat' => 15, 'prix_vente' => 25, 'tva' => 0]);
    CommandeProduit::create(['produit_id' => $this->para->id, 'commande_id' => $commande, 'n_lot' => 'P1', 'qte' => 5, 'qte_achete' => 5, 'prix_achat' => 60, 'prix_vente' => 100, 'tva' => 20]);
    $this->mutuelle = Organisme::create(['nom' => 'Mutuelle test', 'type' => 'mutuelle', 'taux' => 80, 'base' => 'pbr', 'tiers_payant' => true]);
    $this->vente = fn (array $plus = [], bool $avecPara = false) => array_merge([
        'date' => today()->toDateString(), 'paiement' => 'Éspèce', 'montantPaye' => 50, 'remise' => 0,
        'produits' => array_merge(
            [['id' => $this->produit->id, 'label' => $this->produit->label, 'lots' => [['n_lot' => 'L1', 'commande_id' => $commande, 'sortie' => 2, 'prix_vente' => 25]]]],
            $avecPara ? [['id' => $this->para->id, 'label' => $this->para->label, 'lots' => [['n_lot' => 'P1', 'commande_id' => $commande, 'sortie' => 1, 'prix_vente' => 100]]]] : [],
        ),
    ], $plus);
});

it("calcule la part de l'organisme sur la base de remboursement et laisse le reste au patient", function () {
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)([
        'montantPaye' => 118,
        'prise_en_charge' => ['organisme_id' => $this->mutuelle->id, 'immatriculation' => '123456789', 'medecin_nom' => 'Alaoui', 'code_fse' => 'FSE-QR-001'],
    ], true))->assertSessionHasNoErrors();

    $pec = PriseEnCharge::sole();
    $vente = Vente::sole();
    // 2 × 20 (base, plafonnée au prix) × 80 % = 32 ; la crème n'est pas au référentiel : non couverte.
    expect($pec->part_organisme)->toBe(32.0)
        ->and($pec->part_patient)->toBe(118.0)
        ->and($pec->mode)->toBe('tiers_payant')
        ->and($pec->statut)->toBe('a_facturer')
        ->and($pec->code_fse)->toBe('FSE-QR-001')
        ->and(collect($pec->lignes)->firstWhere('produit_id', $this->para->id)['couvert'])->toBeFalse()
        ->and((float) $vente->reste)->toBe(0.0)
        ->and($vente->statut->value)->toBe('payé');
});

it("en AMO CNSS le patient paie tout et garde un relevé pour sa feuille de soins", function () {
    $amo = Organisme::where('type', 'amo')->firstOrFail();
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)([
        'prise_en_charge' => ['organisme_id' => $amo->id, 'patient_nom' => 'Fatima'],
    ]))->assertSessionHasNoErrors();

    $pec = PriseEnCharge::sole();
    expect($pec->mode)->toBe('feuille')->and($pec->statut)->toBe('feuille')
        ->and($pec->part_organisme)->toBe(28.0) // 2 × 20 × 70 %
        ->and((float) Vente::sole()->reste)->toBe(0.0);

    $this->actingAs($this->user)->get(route('ventes.feuille', Vente::sole()))->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('donne un aperçu du calcul au comptoir', function () {
    $this->actingAs($this->user)->postJson('/api/tiers-payant/calcul', [
        'organisme_id' => $this->mutuelle->id, 'taux' => 100,
        'lignes' => [['produit_id' => $this->produit->id, 'qte' => 1, 'prix' => 25]],
    ])->assertOk()->assertJson(['part_organisme' => 20, 'part_patient' => 5, 'tiers_payant' => true]);
});

it("suit le bordereau jusqu'au paiement et reporte un rejet sur le patient", function () {
    foreach ([1, 2] as $i) {
        $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)([
            'montantPaye' => 18, 'prise_en_charge' => ['organisme_id' => $this->mutuelle->id],
        ]))->assertSessionHasNoErrors();
    }
    [$d1, $d2] = PriseEnCharge::orderBy('id')->get();

    $this->actingAs($this->user)->post(route('tiers-payant.bordereaux.creer'), ['organisme_id' => $this->mutuelle->id, 'dossiers' => [$d1->id, $d2->id]])
        ->assertSessionHasNoErrors();
    $b = Bordereau::sole();
    expect($b->montant)->toBe(64.0)->and($d1->fresh()->statut)->toBe('facture');

    // L'organisme rejette un dossier : il sort du bordereau, le patient doit la part.
    $this->actingAs($this->user)->post(route('tiers-payant.dossiers.rejeter', $d2), ['motif' => 'Immatriculation invalide'])->assertSessionHasNoErrors();
    expect($b->fresh()->montant)->toBe(32.0)
        ->and($d2->fresh()->statut)->toBe('rejete')
        ->and((float) $d2->vente->fresh()->reste)->toBe(32.0);

    $this->actingAs($this->user)->post(route('tiers-payant.bordereaux.envoyer', $b))->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('tiers-payant.bordereaux.payer', $b), ['montant' => 32])->assertSessionHasNoErrors();
    expect($b->fresh()->statut)->toBe('paye')->and($d1->fresh()->statut)->toBe('paye');

    $this->actingAs($this->user)->get(route('tiers-payant.bordereaux.pdf', $b))->assertOk();
    $this->actingAs($this->user)->get(route('tiers-payant.index', ['statut' => 'tous']))->assertOk();
});

it('annule la prise en charge non facturée quand la vente est supprimée', function () {
    $this->actingAs($this->user)->post(route('ventes.store'), ($this->vente)([
        'montantPaye' => 18, 'prise_en_charge' => ['organisme_id' => $this->mutuelle->id],
    ]))->assertSessionHasNoErrors();
    $this->actingAs($this->user)->delete(route('ventes.destroy', Vente::sole()));

    expect(PriseEnCharge::sole()->statut)->toBe('annule');
});
