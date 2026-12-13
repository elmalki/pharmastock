<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Application du chef (APK) : ses téléphones (jeton FCM) et le fil des alertes vente / approvisionnement.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chef_appareils', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('jeton_fcm', 512)->unique();
            $table->string('plateforme', 20)->default('android');
            $table->timestamps();
        });

        Schema::create('chef_alertes', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // vente | appro
            $table->string('titre');
            $table->string('corps');
            $table->decimal('montant', 12, 2)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chef_alertes');
        Schema::dropIfExists('chef_appareils');
    }
};
