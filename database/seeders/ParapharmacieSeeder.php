<?php

namespace Database\Seeders;

use App\Models\Categorie;
use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\Produit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Installation parapharmacie (OFFICINE_TYPE=parapharmacie) : comptes, rayons, fournisseurs et produits de démonstration.
 * Le mot de passe des comptes vient de PARA_MDP (jamais écrit dans le code) ; sinon il est tiré au hasard.
 *   php artisan db:seed --class=ParapharmacieSeeder --force
 */
class ParapharmacieSeeder extends Seeder
{
    public function run(): void
    {
        $mdp = env('PARA_MDP') ?: Str::password(16);

        $roles = collect(['Administrateur', 'Pharmacien', 'Vendeur'])
            ->mapWithKeys(fn ($r) => [$r => Role::firstOrCreate(['name' => $r, 'guard_name' => 'web'])]);
        foreach ([
            ['Administrateur', 'Responsable parapharmacie', 'admin@para.kmt-service.com'],
            ['Pharmacien', 'Conseillère beauté', 'conseil@para.kmt-service.com'],
            ['Vendeur', 'Caisse para', 'caisse@para.kmt-service.com'],
        ] as [$role, $nom, $email]) {
            $u = User::firstOrCreate(['email' => $email], ['name' => $nom, 'email_verified_at' => now(), 'password' => Hash::make($mdp)]);
            $roles[$role]->users()->syncWithoutDetaching([$u->id]); // comme DatabaseSeeder (rôles « web »)
        }

        foreach (['Produit', 'Destockage', 'Catégorie', 'Fournisseur', 'Client', 'Approvisionnement', 'Vente'] as $entite) {
            foreach (['Ajouter', 'Modifier', 'Supprimer', 'Lister'] as $action) {
                Permission::firstOrCreate(['name' => "$action $entite", 'guard_name' => 'sanctum']);
            }
        }
        Setting::firstOrCreate(['year' => date('Y')]);

        $rayons = collect(['Visage', 'Corps', 'Solaire', 'Bébé & maman', 'Capillaire', 'Hygiène bucco-dentaire', 'Compléments alimentaires', 'Homme'])
            ->mapWithKeys(fn ($r) => [$r => Categorie::firstOrCreate(['label' => $r])->id]);

        foreach ([
            ['societe' => 'Distributeur dermo-cosmétique (démo)', 'contact' => 'Service commandes', 'adresse' => 'Casablanca'],
            ['societe' => 'Grossiste parapharmacie (démo)', 'contact' => 'Service commandes', 'adresse' => 'Agadir'],
        ] as $f) {
            Fournisseur::firstOrCreate(['societe' => $f['societe']], $f);
        }
        Client::firstOrCreate(['nom' => 'Client comptoir'], ['tel' => '']);

        // Produits de démonstration : noms génériques, marques fictives.
        $produits = [
            ['Crème hydratante peaux sèches', 'DermaSoin', 'Hydra+', '200 ml', 'Visage', 119, 45],
            ['Gel nettoyant peaux grasses', 'DermaSoin', 'Purifiant', '200 ml', 'Visage', 89, 30],
            ['Eau micellaire peaux sensibles', 'DermaSoin', 'Sensi', '400 ml', 'Visage', 129, 60],
            ['Sérum anti-taches', 'Lumière Lab', 'Éclat', '30 ml', 'Visage', 249, 45],
            ['Crème solaire SPF50+ visage', 'SolMaroc', 'Protect', '50 ml', 'Solaire', 159, 30],
            ['Lait solaire SPF50+ enfants', 'SolMaroc', 'Kids', '200 ml', 'Solaire', 189, 30],
            ['Baume émollient peaux atopiques', 'BébéDoux', 'Atopi', '400 ml', 'Bébé & maman', 145, 45],
            ['Liniment oléo-calcaire', 'BébéDoux', 'Change', '500 ml', 'Bébé & maman', 59, 20],
            ['Crème de change', 'BébéDoux', 'Change', '100 ml', 'Bébé & maman', 69, 20],
            ['Shampooing antipelliculaire', 'Capilia', 'Équilibre', '200 ml', 'Capillaire', 99, 30],
            ['Lotion antichute', 'Capilia', 'Force', '100 ml', 'Capillaire', 219, 30],
            ['Dentifrice gencives sensibles', 'OroCare', 'Gencives', '75 ml', 'Hygiène bucco-dentaire', 39, 30],
            ['Bain de bouche sans alcool', 'OroCare', 'Fraîcheur', '500 ml', 'Hygiène bucco-dentaire', 55, 30],
            ['Magnésium + B6', 'VitaNour', 'Vitalité', '60 comprimés', 'Compléments alimentaires', 119, 30],
            ['Vitamine D3 gouttes', 'VitaNour', 'Défenses', '20 ml', 'Compléments alimentaires', 89, 60],
            ['Gel douche surgras', 'DermaSoin', 'Corps', '500 ml', 'Corps', 79, 30],
            ['Déodorant 48 h sans sels d\'aluminium', 'DermaSoin', 'Corps', '50 ml', 'Corps', 65, 30],
            ['Baume après-rasage apaisant', 'Atlas Homme', 'Barbe', '75 ml', 'Homme', 99, 45],
        ];
        foreach ($produits as $i => [$nom, $marque, $gamme, $contenance, $rayon, $prix, $duree]) {
            Produit::firstOrCreate(['barcode' => '20000000'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT)], [
                'label' => "$nom $contenance", 'marque' => $marque, 'gamme' => $gamme, 'dosage' => $contenance,
                'categorie_id' => $rayons[$rayon], 'prix_public' => $prix, 'unite' => 1, 'perissable' => true,
                'ordonnance_requise' => false, 'limit_command' => 5, 'duree_usage_jours' => $duree,
            ]);
        }

        $this->command?->info('Parapharmacie prête : 3 comptes (admin@, conseil@, caisse@para.kmt-service.com), '.count($produits).' produits de démonstration.');
    }
}
