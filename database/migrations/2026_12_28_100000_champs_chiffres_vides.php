<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Une chaîne vide dans un champ chiffré (ex. tel = '' du « Client comptoir ») faisait tomber la page Ventes en 500.
 * On la remplace par NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['clients' => ['tel', 'cin', 'immatriculation'], 'prises_en_charge' => ['patient_nom', 'immatriculation', 'cin', 'code_fse']] as $table => $champs) {
            foreach ($champs as $c) {
                DB::table($table)->where($c, '')->update([$c => null]);
            }
        }
    }

    public function down(): void
    {
    }
};
