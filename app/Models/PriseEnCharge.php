<?php

namespace App\Models;

use App\Casts\Chiffre;
use Illuminate\Database\Eloquent\Model;

/** Part d'une vente prise en charge par un organisme (tiers payant ou feuille de soins du patient). */
class PriseEnCharge extends Model
{
    protected $table = 'prises_en_charge';

    protected $guarded = ['id'];

    protected $casts = [
        'lignes' => 'array', 'date_ordonnance' => 'date:Y-m-d', 'taux' => 'float',
        'montant_total' => 'float', 'montant_remboursable' => 'float', 'part_organisme' => 'float', 'part_patient' => 'float',
        // Chiffrés en base (clé APP_KEY) : voir la migration chiffrement_donnees_patients.
        'patient_nom' => Chiffre::class, 'immatriculation' => Chiffre::class, 'cin' => Chiffre::class, 'code_fse' => Chiffre::class,
    ];

    public function vente()
    {
        return $this->belongsTo(Vente::class)->withTrashed();
    }

    public function organisme()
    {
        return $this->belongsTo(Organisme::class);
    }

    public function bordereau()
    {
        return $this->belongsTo(Bordereau::class);
    }
}
