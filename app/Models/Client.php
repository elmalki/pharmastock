<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFactory;
    protected $fillable = ['nom', 'tel', 'cin', 'immatriculation', 'organisme_id', 'beneficiaire'];

    public function organisme()
    {
        return $this->belongsTo(Organisme::class);
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class);
    }
}
