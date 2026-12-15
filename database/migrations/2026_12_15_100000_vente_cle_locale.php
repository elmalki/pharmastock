<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Vente faite sans internet : la caisse lui donne une clé, pour qu'un renvoi ne l'enregistre jamais deux fois.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventes', function (Blueprint $table) {
            $table->string('cle_locale', 40)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('ventes', function (Blueprint $table) {
            $table->dropUnique(['cle_locale']);
            $table->dropColumn('cle_locale');
        });
    }
};
