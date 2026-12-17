<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Journal de sécurité : connexions, échecs, double authentification, documents patients produits. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_securite', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('evenement', 40);
            $t->string('ip', 45)->nullable();
            $t->string('appareil', 255)->nullable();
            $t->json('details')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['evenement', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_securite');
    }
};
