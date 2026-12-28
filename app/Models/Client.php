<?php

namespace App\Models;

use App\Casts\Chiffre;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFactory;
    protected $fillable = ['nom', 'tel', 'cin', 'immatriculation', 'organisme_id', 'beneficiaire'];

    // Chiffrés en base (clé APP_KEY). Le nom reste en clair pour la recherche au comptoir.
    protected $casts = ['tel' => Chiffre::class, 'cin' => Chiffre::class, 'immatriculation' => Chiffre::class];

    public function organisme()
    {
        return $this->belongsTo(Organisme::class);
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class);
    }
}
