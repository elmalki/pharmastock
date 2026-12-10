<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - ventes : client Dwayno reconnu à la caisse, bon de fidélité utilisé (parapharmacie), état de l'envoi à Dwayno.
 * - produits : champs de parapharmacie (marque, gamme, durée d'usage pour le rappel « bientôt fini »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventes', function (Blueprint $table) {
            $table->unsignedBigInteger('dwayno_client_id')->nullable();
            $table->string('dwayno_client', 80)->nullable();
            $table->string('bon_code', 20)->nullable();
            $table->decimal('bon_montant', 10, 2)->default(0);
            $table->timestamp('dwayno_envoye_le')->nullable();
            $table->string('dwayno_erreur', 255)->nullable();
            $table->index(['dwayno_client_id', 'dwayno_envoye_le']);
        });

        Schema::table('produits', function (Blueprint $table) {
            $table->string('marque', 80)->nullable();
            $table->string('gamme', 80)->nullable();
            $table->unsignedSmallInteger('duree_usage_jours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ventes', function (Blueprint $table) {
            $table->dropIndex(['dwayno_client_id', 'dwayno_envoye_le']);
            $table->dropColumn(['dwayno_client_id', 'dwayno_client', 'bon_code', 'bon_montant', 'dwayno_envoye_le', 'dwayno_erreur']);
        });
        Schema::table('produits', function (Blueprint $table) {
            $table->dropColumn(['marque', 'gamme', 'duree_usage_jours']);
        });
    }
};
