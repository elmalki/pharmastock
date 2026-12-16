<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVenteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => 'required|date',
            'paiement' => 'required|string',
            'client_id' => 'nullable|exists:clients,id',
            'n_facture' => 'nullable|string|max:255',
            'cle_locale' => 'nullable|string|max:40',
            'dateEcheance' => 'nullable|date',
            'montantPaye' => 'required|numeric',
            'remise' => 'nullable|numeric|min:0|max:100',
            'dwayno_client_id' => 'nullable|integer|min:1',
            'dwayno_client' => 'nullable|string|max:80',
            'bon_code' => 'nullable|string|max:20',
            // Prise en charge AMO / mutuelle (facultative)
            'prise_en_charge' => 'nullable|array',
            'prise_en_charge.organisme_id' => 'required_with:prise_en_charge|exists:organismes,id',
            'prise_en_charge.taux' => 'nullable|numeric|min:0|max:100',
            'prise_en_charge.patient_nom' => 'nullable|string|max:120',
            'prise_en_charge.immatriculation' => 'nullable|string|max:40',
            'prise_en_charge.cin' => 'nullable|string|max:20',
            'prise_en_charge.beneficiaire' => 'nullable|in:assure,conjoint,enfant',
            'prise_en_charge.medecin_nom' => 'nullable|string|max:120',
            'prise_en_charge.medecin_inpe' => 'nullable|string|max:30',
            'prise_en_charge.date_ordonnance' => 'nullable|date',
            'prise_en_charge.code_fse' => 'nullable|string|max:255',
            'produits' => 'required|array|min:1',
            'produits.*.id' => 'required|exists:produits,id',
            'produits.*.lots' => 'required|array|min:1',
            'produits.*.lots.*.n_lot' => 'required|string',
            'produits.*.lots.*.commande_id' => 'required|integer',
            'produits.*.lots.*.sortie' => 'required|integer',
            'produits.*.lots.*.prix_vente' => 'required|numeric|min:0',
        ];
    }

    public function attributes(): array
    {
        return [
            'date' => 'date',
            'paiement' => 'mode de paiement',
            'client_id' => 'client',
            'n_facture' => 'numéro de facture',
            'dateEcheance' => 'date d\'échéance',
            'montantPaye' => 'montant payé',
            'remise' => 'remise',
            'produits' => 'produits',
            'produits.*.id' => 'produit',
            'produits.*.lots' => 'lots',
            'produits.*.lots.*.n_lot' => 'numéro de lot',
            'produits.*.lots.*.commande_id' => 'commande',
            'produits.*.lots.*.sortie' => 'quantité',
            'produits.*.lots.*.prix_vente' => 'prix de vente',
        ];
    }
}
