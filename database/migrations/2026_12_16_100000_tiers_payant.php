<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Tiers payant et feuille de soins :
 * - organismes (AMO CNSS, mutuelles, assurances, conventions), chacun avec son taux et sa base de calcul ;
 * - le patient garde son organisme et son immatriculation ;
 * - chaque vente couverte a sa prise en charge (part organisme / part patient, médecin, code FSE) ;
 * - les prises en charge en tiers payant sont regroupées en bordereaux envoyés puis payés par l'organisme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicaments_reference', function (Blueprint $t) {
            $t->decimal('prix_br', 10, 2)->nullable()->after('ph'); // base de remboursement
        });

        Schema::create('organismes', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->string('type', 20)->default('mutuelle'); // amo, mutuelle, assurance, convention
            $t->decimal('taux', 5, 2)->default(70);
            $t->string('base', 10)->default('pbr'); // pbr : base de remboursement du référentiel ; prix : prix vendu
            $t->boolean('tiers_payant')->default(false); // la pharmacie facture l'organisme (sinon le patient paie tout)
            $t->unsignedSmallInteger('delai_paiement_jours')->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });

        Schema::table('clients', function (Blueprint $t) {
            $t->string('cin', 20)->nullable()->after('tel');
            $t->string('immatriculation', 40)->nullable()->after('cin');
            $t->foreignId('organisme_id')->nullable()->after('immatriculation')->constrained('organismes')->nullOnDelete();
            $t->string('beneficiaire', 20)->nullable()->after('organisme_id'); // assure, conjoint, enfant
        });

        Schema::create('bordereaux', function (Blueprint $t) {
            $t->id();
            $t->string('numero', 30)->unique();
            $t->foreignId('organisme_id')->constrained('organismes');
            $t->date('date');
            $t->decimal('montant', 12, 2)->default(0);
            $t->decimal('montant_recu', 12, 2)->default(0);
            $t->string('statut', 15)->default('ouvert'); // ouvert, envoye, partiel, paye
            $t->date('envoye_le')->nullable();
            $t->date('paye_le')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('prises_en_charge', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vente_id')->unique()->constrained('ventes')->cascadeOnDelete();
            $t->foreignId('organisme_id')->constrained('organismes');
            $t->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $t->string('patient_nom')->nullable();
            $t->string('immatriculation', 40)->nullable();
            $t->string('cin', 20)->nullable();
            $t->string('beneficiaire', 20)->nullable();
            $t->string('medecin_nom')->nullable();
            $t->string('medecin_inpe', 30)->nullable();
            $t->date('date_ordonnance')->nullable();
            $t->string('code_fse', 255)->nullable(); // code (QR) de la feuille de soins électronique
            $t->string('mode', 15); // tiers_payant, feuille (le patient se fait rembourser)
            $t->decimal('taux', 5, 2);
            $t->decimal('montant_total', 12, 2);
            $t->decimal('montant_remboursable', 12, 2);
            $t->decimal('part_organisme', 12, 2);
            $t->decimal('part_patient', 12, 2);
            $t->json('lignes')->nullable();
            $t->string('statut', 15)->default('a_facturer'); // a_facturer, facture, paye, rejete, annule
            $t->string('motif_rejet')->nullable();
            $t->foreignId('bordereau_id')->nullable()->constrained('bordereaux')->nullOnDelete();
            $t->timestamps();
            $t->index(['organisme_id', 'statut']);
        });

        // Point de départ : l'AMO de la CNSS (le patient paie, puis se fait rembourser avec sa feuille de soins).
        // Taux et base modifiables dans « Tiers payant > Organismes ».
        DB::table('organismes')->insert([
            'nom' => 'AMO – CNSS', 'type' => 'amo', 'taux' => 70, 'base' => 'pbr', 'tiers_payant' => false,
            'actif' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('prises_en_charge');
        Schema::dropIfExists('bordereaux');
        Schema::table('clients', function (Blueprint $t) {
            $t->dropConstrainedForeignId('organisme_id');
            $t->dropColumn(['cin', 'immatriculation', 'beneficiaire']);
        });
        Schema::dropIfExists('organismes');
        Schema::table('medicaments_reference', fn (Blueprint $t) => $t->dropColumn('prix_br'));
    }
};
