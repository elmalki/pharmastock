<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Référentiel public des médicaments (CNOPS, data.gov.ma) : sert à créer les fiches produits en un scan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicaments_reference', function (Blueprint $table) {
            $table->id();
            $table->string('code_ean', 13)->nullable()->unique();
            $table->string('nom');
            $table->string('dci')->nullable();
            $table->string('dosage', 60)->nullable();
            $table->string('forme')->nullable();
            $table->string('presentation')->nullable();
            $table->unsignedSmallInteger('unites_boite')->nullable();
            $table->decimal('ppv', 10, 2)->nullable();
            $table->decimal('ph', 10, 2)->nullable();
            $table->string('type', 10)->nullable();
            $table->unsignedTinyInteger('taux_remboursement')->nullable();
            $table->string('source', 30)->default('cnops-2014');
            $table->timestamps();
            $table->index('nom');
            $table->index('dci');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicaments_reference');
    }
};
