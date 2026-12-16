<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Une ligne du référentiel public des médicaments. Les prix datent de 2014 : à vérifier avant la vente. */
class MedicamentReference extends Model
{
    protected $table = 'medicaments_reference';

    protected $guarded = ['id'];

    protected $casts = ['ppv' => 'decimal:2', 'ph' => 'decimal:2', 'prix_br' => 'decimal:2', 'unites_boite' => 'integer'];

    public function scopeRecherche(Builder $q, string $terme): Builder
    {
        $terme = trim($terme);
        if (preg_match('/^\d{13}$/', $terme)) {
            return $q->where('code_ean', $terme);
        }

        return $q->where(fn ($q) => $q->where('nom', 'like', $terme.'%')->orWhere('nom', 'like', '% '.$terme.'%')->orWhere('dci', 'like', $terme.'%'))
            ->orderByRaw('CASE WHEN nom LIKE ? THEN 0 ELSE 1 END', [$terme.'%'])
            ->orderBy('nom');
    }

    /** Fiche produit du stock créée depuis le référentiel (ou retrouvée par son code-barres). */
    public function versProduit(): Produit
    {
        if ($this->code_ean && $existant = Produit::withTrashed()->where('barcode', $this->code_ean)->first()) {
            if ($existant->trashed()) {
                $existant->restore();
            }

            return $existant;
        }

        return Produit::create([
            'barcode' => $this->code_ean,
            'label' => $this->nom,
            'dci' => $this->dci,
            'forme' => $this->forme,
            'dosage' => $this->dosage,
            'unite' => $this->unites_boite ?: 1,
            'description' => $this->presentation,
            'perissable' => true,
            'prix_public' => $this->ppv,
            'generated' => false,
        ]);
    }
}
