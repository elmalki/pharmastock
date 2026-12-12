<?php

use App\Models\User;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['demo.cle' => 'cle-test', 'demo.email' => 'demo@pharma.test']);
    $this->demo = User::factory()->create(['email' => 'demo@pharma.test']);
});

function serviceDemo(bool $ok = true, string $expire = '+12 hours'): void
{
    Http::fake([
        'kmt-service.com/api/demo/verifier' => Http::response($ok
            ? ['ok' => true, 'app' => 'pharmastock', 'code' => 'ABC123', 'expire' => now()->modify($expire)->toIso8601String()]
            : ['ok' => false], $ok ? 200 : 401),
        'kmt-service.com/api/demo/evenements' => Http::response(['ok' => true]),
    ]);
}

it('connecte le visiteur au compte de démo avec un jeton valide', function () {
    serviceDemo();
    $this->get('/demo/entrer?jeton=J1')->assertRedirect(route('dashboard'))->assertSessionHas('demo_jeton', 'J1')->assertSessionHas('demo_code', 'ABC123');
    $this->assertAuthenticatedAs($this->demo);
    Http::assertSent(fn (RequeteHttp $r) => $r->url() === 'https://kmt-service.com/api/demo/verifier'
        && $r->header('X-Cle-App')[0] === 'cle-test' && $r['jeton'] === 'J1');
});

it('renvoie vers le site si le jeton est refusé, ou sans clé', function () {
    serviceDemo(false);
    $this->get('/demo/entrer?jeton=FAUX')->assertRedirect('https://kmt-service.com/demo/');
    $this->assertGuest('web');

    config(['demo.cle' => null]);
    $this->get('/demo/entrer?jeton=J1')->assertRedirect('https://kmt-service.com/demo/');
    $this->assertGuest('web');
});

it('journalise pages et actions par lots, sans contenu de formulaire', function () {
    serviceDemo();
    $this->get('/demo/entrer?jeton=J1');
    $this->withoutVite();
    for ($i = 0; $i < 19; $i++) {
        $this->get('/inventaire')->assertOk();
    }
    $this->postJson('/inventaire/produit', ['label' => 'Secret patient', 'prix_public' => 5]);
    app()->terminate();

    Http::assertSent(function (RequeteHttp $r) {
        if (! str_ends_with($r->url(), '/api/demo/evenements')) {
            return false;
        }
        $evts = $r['evenements'];

        return $r['jeton'] === 'J1' && count($evts) === 20
            && $evts[0]['type'] === 'page' && $evts[0]['chemin'] === '/inventaire' && $evts[0]['titre'] === 'Inventaire initial'
            && $evts[19] === ['t' => $evts[19]['t'], 'type' => 'action', 'chemin' => '/inventaire/produit', 'titre' => 'inventaire.produit', 'detail' => 'POST réussi']
            && ! str_contains(json_encode($evts), 'Secret');
    });
});

it("ne journalise rien hors démo et protège le compte partagé", function () {
    serviceDemo();
    $this->withoutVite()->actingAs($this->demo)->get('/inventaire')->assertOk();
    app()->terminate();
    Http::assertNothingSent();
    auth('web')->logout();

    $this->get('/demo/entrer?jeton=J1');
    $this->put('/user/password', ['current_password' => 'password', 'password' => 'x12345678', 'password_confirmation' => 'x12345678'])
        ->assertRedirect()->assertSessionHas('message');
    $this->deleteJson('/users/'.$this->demo->id)->assertForbidden();
    expect(User::find($this->demo->id))->not->toBeNull();
});

it('termine la démo quand le jeton a expiré', function () {
    serviceDemo(true, '-1 minute');
    $this->get('/demo/entrer?jeton=J1');
    $this->get('/dashboard')->assertRedirect('https://kmt-service.com/demo/');
    $this->assertGuest('web');
});
