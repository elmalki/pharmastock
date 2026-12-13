<?php

use App\Models\User;
use App\Services\NotifChef;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Pharmacien', 'sanctum');
    Role::findOrCreate('Vendeur', 'sanctum');
    $this->chef = User::factory()->create(['email' => 'chef@test.ma', 'password' => bcrypt('secret-1234')]);
    $this->chef->assignRole('Pharmacien');
});

it('connecte le chef et refuse les autres', function () {
    $this->postJson('/api/chef/connexion', ['email' => 'chef@test.ma', 'password' => 'secret-1234', 'appareil' => 'Pixel'])
        ->assertOk()->assertJsonStructure(['jeton', 'utilisateur', 'officine', 'type']);

    $this->postJson('/api/chef/connexion', ['email' => 'chef@test.ma', 'password' => 'faux'])->assertStatus(422);

    $vendeur = User::factory()->create(['email' => 'v@test.ma', 'password' => bcrypt('secret-1234')]);
    $vendeur->assignRole('Vendeur');
    $this->postJson('/api/chef/connexion', ['email' => 'v@test.ma', 'password' => 'secret-1234'])->assertStatus(422);
});

it('donne le tableau de bord avec un jeton, et 401 sans', function () {
    $this->getJson('/api/chef/tableau')->assertStatus(401);

    $jeton = $this->chef->createToken('chef:test', ['chef'])->plainTextToken;
    $this->withToken($jeton)->getJson('/api/chef/tableau')->assertOk()
        ->assertJsonStructure(['jour' => ['ventes', 'ca', 'encaisse', 'benefice', 'ca_hier'], 'mois', 'semaine', 'stock' => ['rupture', 'critique', 'perimes', 'bientot', 'a_commander'], 'top', 'credits', 'push'])
        ->assertJsonCount(7, 'semaine')->assertJsonPath('push', false);
});

it('enregistre le téléphone et sert le fil des alertes', function () {
    $jeton = $this->chef->createToken('chef:test', ['chef'])->plainTextToken;
    $this->withToken($jeton)->postJson('/api/chef/appareil', ['jeton_fcm' => 'tel-1'])->assertOk();
    $this->withToken($jeton)->postJson('/api/chef/appareil', ['jeton_fcm' => 'tel-1'])->assertOk();
    expect(DB::table('chef_appareils')->count())->toBe(1);

    NotifChef::publier('vente', 'Vente #12', '150,00 MAD', 150, 12);
    NotifChef::publier('appro', 'Approvisionnement reçu', 'Sothema · bon 7', 900, 3);

    $r = $this->withToken($jeton)->getJson('/api/chef/alertes')->assertOk()->assertJsonCount(2, 'alertes');
    $premier = $r->json('alertes.1.id');
    $this->withToken($jeton)->getJson('/api/chef/alertes?apres='.$premier)->assertJsonCount(1, 'alertes')
        ->assertJsonPath('alertes.0.type', 'appro');

    $this->withToken($jeton)->postJson('/api/chef/deconnexion', ['jeton_fcm' => 'tel-1'])->assertOk();
    expect(DB::table('chef_appareils')->count())->toBe(0)
        ->and($this->chef->tokens()->count())->toBe(0);
});

it('pousse en FCM quand le compte Firebase est déposé, et oublie un téléphone désinstallé', function () {
    $cle = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($cle, $pem);
    $fichier = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($fichier, json_encode(['project_id' => 'pharma-test', 'client_email' => 'x@pharma-test.iam.gserviceaccount.com', 'private_key' => $pem]));
    config(['chef.fcm_compte' => $fichier]);

    DB::table('chef_appareils')->insert([
        ['user_id' => $this->chef->id, 'jeton_fcm' => 'bon', 'plateforme' => 'android', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->chef->id, 'jeton_fcm' => 'parti', 'plateforme' => 'android', 'created_at' => now(), 'updated_at' => now()],
    ]);
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'acces-1']),
        'fcm.googleapis.com/*' => fn ($req) => $req['message']['token'] === 'parti'
            ? Http::response(['error' => ['status' => 'NOT_FOUND']], 404)
            : Http::response(['name' => 'ok']),
    ]);

    NotifChef::pousser('vente', 'Vente #1', '10,00 MAD', 1);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'projects/pharma-test/messages:send')
        && $req->hasHeader('Authorization', 'Bearer acces-1')
        && $req['message']['notification']['title'] === 'Vente #1');
    expect(DB::table('chef_appareils')->pluck('jeton_fcm')->all())->toBe(['bon']);
    unlink($fichier);
});

it('ne pousse rien sans compte Firebase', function () {
    config(['chef.fcm_compte' => '/nulle/part.json']);
    Http::fake();
    NotifChef::pousser('vente', 'Vente #1', '10,00 MAD', 1);
    Http::assertNothingSent();
});
