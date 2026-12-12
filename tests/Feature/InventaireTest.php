<?php

use App\Models\CommandeProduit;
use App\Models\MedicamentReference;
use App\Models\MouvementStock;
use App\Models\Produit;
use App\Models\User;
use App\Services\Inventaire;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->user = User::factory()->create();
    MedicamentReference::create([
        'code_ean' => '6118000080633', 'nom' => 'GLUCOPHAGE 850', 'dci' => 'METFORMINE', 'unites_boite' => 30, 'ppv' => 27.30, 'ph' => 18.50,
    ]);
});

it('lit un EAN-13 et un DataMatrix GS1 (produit, péremption, lot)', function () {
    expect(Inventaire::lireCode('6118000080633'))->toBe(['ean' => '6118000080633', 'expiration' => null, 'lot' => null])
        ->and(Inventaire::lireCode("]d201061180000806331727083110AB12C\x1D21XYZ9"))
        ->toBe(['ean' => '6118000080633', 'expiration' => '2027-08-31', 'lot' => 'AB12C'])
        ->and(Inventaire::lireCode('(01)06118000080633(17)280200(10)L77'))
        ->toBe(['ean' => '6118000080633', 'expiration' => '2028-02-29', 'lot' => 'L77']);
});

it('lit les dates de péremption saisies', function () {
    expect(Inventaire::lireDate('08/27'))->toBe('2027-08-31')
        ->and(Inventaire::lireDate('15/03/2028'))->toBe('2028-03-15')
        ->and(Inventaire::lireDate('2027-02'))->toBe('2027-02-28')
        ->and(Inventaire::lireDate('13/27'))->toBeNull()
        ->and(Inventaire::lireDate('n/a'))->toBeNull();
});

it('scanne une boîte du référentiel, crée la fiche et compte le stock', function () {
    $this->actingAs($this->user)->postJson('/inventaire/scan', ['code' => "0106118000080633172708311042A"])
        ->assertOk()->assertJsonPath('produit.label', 'GLUCOPHAGE 850')->assertJsonPath('expiration', '2027-08-31')->assertJsonPath('lot', '42A');

    $produit = Produit::where('barcode', '6118000080633')->firstOrFail();
    $this->actingAs($this->user)->postJson('/inventaire/lignes', ['produit_id' => $produit->id, 'qte' => 3, 'expiration' => '08/27', 'lot' => '42A'])
        ->assertOk()->assertJsonPath('stats.boites', 3);
    $this->actingAs($this->user)->postJson('/inventaire/lignes', ['produit_id' => $produit->id, 'qte' => 2, 'expiration' => '08/27', 'lot' => '42A'])
        ->assertOk()->assertJsonPath('ligne.qte', 5);

    $lot = CommandeProduit::firstOrFail();
    expect((int) $produit->fresh()->qte)->toBe(5)
        ->and((float) $lot->prix_achat)->toBe(18.5)
        ->and($lot->expirationDate->toDateString())->toBe('2027-08-31')
        ->and((int) MouvementStock::where('type', 'ajustement')->sum('quantite'))->toBe(5);
});

it('répond 404 pour un code inconnu puis crée la fiche', function () {
    $this->actingAs($this->user)->postJson('/inventaire/scan', ['code' => '3401234567890'])->assertNotFound()->assertJsonPath('code', '3401234567890');
    $this->actingAs($this->user)->postJson('/inventaire/produit', ['barcode' => '3401234567890', 'label' => 'Crème X', 'prix_public' => 99])
        ->assertOk()->assertJsonPath('label', 'Crème X');
});

it('refuse une péremption illisible et retire une ligne non vendue', function () {
    $produit = Produit::create(['label' => 'Doliprane', 'prix_public' => 15]);
    $this->actingAs($this->user)->postJson('/inventaire/lignes', ['produit_id' => $produit->id, 'qte' => 1, 'expiration' => '2027'])->assertStatus(422);
    $id = $this->actingAs($this->user)->postJson('/inventaire/lignes', ['produit_id' => $produit->id, 'qte' => 4])->json('ligne.id');
    $this->actingAs($this->user)->deleteJson("/inventaire/lignes/{$id}")->assertOk()->assertJsonPath('stats.boites', 0);
});

it('importe un fichier Excel et signale les lignes refusées', function () {
    Produit::create(['barcode' => '6111111111111', 'label' => 'Aspro', 'prix_public' => 12]);
    $classeur = new Spreadsheet();
    $classeur->getActiveSheet()->fromArray([
        ['Code-barres', 'Désignation', 'Quantité', 'Péremption (MM/AA)', 'Lot', 'Prix de vente'],
        ['6111111111111', 'Aspro', 10, '05/28', 'A1', 12],
        ['6118000080633', '', 4, '01/27', '', ''],
        ['', 'Savon Y', 6, '', '', 25],
        ['', 'Mystère', 2, '', '', ''],
        ['6111111111111', 'Aspro', '', '', '', ''],
        ['6111111111111', 'Aspro', 1, '99/99', '', ''],
    ], null, 'A1', true);
    $chemin = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
    (new Xlsx($classeur))->save($chemin);

    $rapport = $this->actingAs($this->user)->post('/inventaire/import', ['fichier' => new UploadedFile($chemin, 'inventaire.xlsx', null, null, true)], ['Accept' => 'application/json'])
        ->assertOk()->json('rapport');

    expect($rapport['ajoutees'])->toBe(3)->and($rapport['boites'])->toBe(20)->and($rapport['creees'])->toBe(1)
        ->and($rapport['ignorees'])->toBe(1)->and(array_column($rapport['erreurs'], 'ligne'))->toBe([5, 7])
        ->and(Produit::where('label', 'Savon Y')->value('prix_public'))->toEqual(25);
});

it("télécharge le modèle et ouvre la page d'inventaire", function () {
    $this->actingAs($this->user)->get('/inventaire/modele')->assertOk()->assertDownload('inventaire_modele.xlsx');
    $this->withoutVite()->actingAs($this->user)->get('/inventaire')->assertOk();
});
