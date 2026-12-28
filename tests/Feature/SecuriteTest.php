<?php

use App\Models\Client;
use App\Models\JournalSecurite;
use App\Models\User;
use App\Models\Vente;
use App\Services\NotifChef;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Pharmacien', 'sanctum');
    Role::findOrCreate('Vendeur', 'sanctum');
    $this->pharmacien = User::factory()->create(['email' => 'ph@test.ma', 'password' => bcrypt('secret-1234')]);
    $this->pharmacien->assignRole('Pharmacien');
    $this->avecDoubleAuth = function (User $u): string {
        $g = new Google2FA;
        $secret = $g->generateSecretKey();
        $u->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['RECUP-0001'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $secret;
    };
});

it('chiffre en base les données identifiantes du patient', function () {
    $c = Client::create(['nom' => 'Fatima Zahra', 'tel' => '0612345678', 'cin' => 'JB123456', 'immatriculation' => '123456789']);
    $brut = DB::table('clients')->find($c->id);

    expect($brut->nom)->toBe('Fatima Zahra')                      // reste en clair pour la recherche
        ->and($brut->cin)->not->toContain('JB123456')
        ->and($brut->tel)->not->toContain('0612')
        ->and(Crypt::decryptString($brut->immatriculation))->toBe('123456789')
        ->and(Client::find($c->id)->cin)->toBe('JB123456');
});

it('chiffre les données déjà en clair au déploiement, sans chiffrer deux fois', function () {
    $id = DB::table('clients')->insertGetId(['nom' => 'Ancien', 'tel' => '0699999999', 'cin' => 'X1', 'created_at' => now(), 'updated_at' => now()]);
    $migration = include database_path('migrations/2026_12_17_100000_chiffrement_donnees_patients.php');
    $migration->up();
    $migration->up();

    expect(DB::table('clients')->find($id)->tel)->not->toBe('0699999999')
        ->and(Client::find($id)->tel)->toBe('0699999999')
        ->and(Client::find($id)->cin)->toBe('X1');
});

it('impose la double authentification au pharmacien, pas au vendeur ni à la démo', function () {
    config(['securite.double_auth_obligatoire' => true]);

    $this->actingAs($this->pharmacien)->get('/dashboard')->assertRedirect(route('profile.show'));
    $this->actingAs($this->pharmacien)->get(route('profile.show'))->assertOk();
    $this->actingAs($this->pharmacien)->withSession(['demo_jeton' => 'x'])->get('/dashboard')->assertOk();

    $vendeur = User::factory()->create();
    $vendeur->assignRole('Vendeur');
    $this->flushSession();
    $this->actingAs($vendeur)->get("/dashboard")->assertOk();

    ($this->avecDoubleAuth)($this->pharmacien);
    $this->flushSession();
    $this->actingAs($this->pharmacien->fresh())->get("/dashboard")->assertOk();
});

it('demande le code à 6 chiffres dans l\'application du chef', function () {
    config(['securite.double_auth_obligatoire' => true]);
    $identifiants = ['email' => 'ph@test.ma', 'password' => 'secret-1234'];

    // Obligatoire mais pas encore activée : refus avec explication.
    $this->postJson('/api/chef/connexion', $identifiants)->assertStatus(422)->assertJsonValidationErrors('email');

    $secret = ($this->avecDoubleAuth)($this->pharmacien);
    $this->postJson('/api/chef/connexion', $identifiants)->assertStatus(422)->assertJsonValidationErrors('code');
    $this->postJson('/api/chef/connexion', $identifiants + ['code' => '000000'])->assertStatus(422)->assertJsonValidationErrors('code');
    $this->postJson('/api/chef/connexion', $identifiants + ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk()->assertJsonStructure(['jeton']);

    // Code de récupération : valable une seule fois.
    $this->postJson('/api/chef/connexion', $identifiants + ['code' => 'RECUP-0001'])->assertOk();
    $this->postJson('/api/chef/connexion', $identifiants + ['code' => 'RECUP-0001'])->assertStatus(422);

    expect(JournalSecurite::where('evenement', 'app_chef')->count())->toBe(2)
        ->and(JournalSecurite::where('evenement', 'double_auth_echec')->count())->toBe(2);
});

it('note les échecs de connexion et montre la page sécurité au pharmacien seulement', function () {
    $this->post('/login', ['email' => 'ph@test.ma', 'password' => 'faux']);
    expect(JournalSecurite::where('evenement', 'connexion_echec')->value('details'))->toBe(['email' => 'ph@test.ma']);

    $this->actingAs($this->pharmacien)->get(route('securite.index'))->assertOk();
    $vendeur = User::factory()->create();
    $vendeur->assignRole('Vendeur');
    $this->flushSession();
    $this->actingAs($vendeur)->get(route('securite.index'))->assertForbidden();
});

it('envoie les en-têtes de sécurité', function () {
    $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Permissions-Policy');
});

it('n\'envoie jamais le nom du patient dans la notification du chef', function () {
    $client = Client::create(['nom' => 'Fatima Zahra']);
    $vente = new Vente(['subtotal' => 100, 'remise_amount' => 0, 'reste' => 20]);
    $vente->id = 99;
    $vente->n_facture = 'F-99';
    $vente->client_id = $client->id;
    $vente->setRelation('client', $client);

    NotifChef::vente($vente);

    expect(DB::table('chef_alertes')->value('corps'))->not->toContain('Fatima');
});

it('ne fait pas tomber les ventes quand un champ chiffré est vide ou resté en clair', function () {
    $id = DB::table('clients')->insertGetId(['nom' => 'Client comptoir', 'tel' => '', 'cin' => 'EN-CLAIR', 'created_at' => now(), 'updated_at' => now()]);
    $c = Client::find($id);

    expect($c->tel)->toBeNull()->and($c->cin)->toBe('EN-CLAIR')->and($c->toArray())->toBeArray();

    $migration = include database_path('migrations/2026_12_28_100000_champs_chiffres_vides.php');
    $migration->up();
    expect(DB::table('clients')->find($id)->tel)->toBeNull();
});
