<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Relevé des dossiers tiers payant envoyé à un organisme, puis réglé par lui. */
class Bordereau extends Model
{
    protected $table = 'bordereaux';

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date:Y-m-d', 'envoye_le' => 'date:Y-m-d', 'paye_le' => 'date:Y-m-d', 'montant' => 'float', 'montant_recu' => 'float'];

    public function organisme()
    {
        return $this->belongsTo(Organisme::class);
    }

    public function dossiers()
    {
        return $this->hasMany(PriseEnCharge::class);
    }

    public static function prochainNumero(): string
    {
        $annee = now()->year;
        $n = static::where('numero', 'like', "BR-{$annee}-%")->count() + 1;
        while (static::where('numero', sprintf('BR-%d-%04d', $annee, $n))->exists()) {
            $n++;
        }

        return sprintf('BR-%d-%04d', $annee, $n);
    }
}
