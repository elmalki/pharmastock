<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Données identifiantes des patients chiffrées en base (AES-256 avec la clé APP_KEY) :
 * une base ou une sauvegarde volée ne les montre pas sans la clé.
 * Le nom du client reste en clair (recherche au comptoir) ; le nom du patient d'un dossier AMO est chiffré.
 */
return new class extends Migration
{
    private const CHAMPS = [
        'clients' => ['tel', 'cin', 'immatriculation'],
        'prises_en_charge' => ['patient_nom', 'immatriculation', 'cin', 'code_fse'],
    ];

    public function up(): void
    {
        foreach (self::CHAMPS as $table => $champs) {
            Schema::table($table, function (Blueprint $t) use ($champs) {
                foreach ($champs as $c) {
                    $t->text($c)->nullable()->change();
                }
            });
            $this->convertir($table, $champs, true);
        }
    }

    public function down(): void
    {
        foreach (self::CHAMPS as $table => $champs) {
            $this->convertir($table, $champs, false);
        }
    }

    private function convertir(string $table, array $champs, bool $chiffrer): void
    {
        DB::table($table)->select(array_merge(['id'], $champs))->orderBy('id')->chunkById(500, function ($lignes) use ($table, $champs, $chiffrer) {
            foreach ($lignes as $l) {
                $maj = [];
                foreach ($champs as $c) {
                    $v = $l->$c;
                    if ($v === null || $v === '') {
                        continue;
                    }
                    $dejaChiffre = $this->chiffre($v);
                    if ($chiffrer && ! $dejaChiffre) {
                        $maj[$c] = Crypt::encryptString($v);
                    } elseif (! $chiffrer && $dejaChiffre) {
                        $maj[$c] = Crypt::decryptString($v);
                    }
                }
                if ($maj) {
                    DB::table($table)->where('id', $l->id)->update($maj);
                }
            }
        });
    }

    private function chiffre(string $v): bool
    {
        try {
            Crypt::decryptString($v);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
