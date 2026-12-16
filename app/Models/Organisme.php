<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AMO, mutuelle, assurance ou convention qui rembourse une partie des médicaments. */
class Organisme extends Model
{
    protected $fillable = ['nom', 'type', 'taux', 'base', 'tiers_payant', 'delai_paiement_jours', 'actif'];

    protected $casts = ['taux' => 'float', 'tiers_payant' => 'boolean', 'actif' => 'boolean', 'delai_paiement_jours' => 'integer'];

    public function prisesEnCharge()
    {
        return $this->hasMany(PriseEnCharge::class);
    }
}
