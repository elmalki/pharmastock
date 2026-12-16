<?php

/*
 * Type d'installation. Une installation = une caisse et un stock séparés.
 * - pharmacie : médicaments (référentiel CNOPS, ordonnance, FEFO). Jamais de points de fidélité.
 * - parapharmacie : prix libres (marge), TVA 20 %, marques ; les achats donnent des points (via Dwayno).
 */
return [
    'type' => env('OFFICINE_TYPE', 'pharmacie') === 'parapharmacie' ? 'parapharmacie' : 'pharmacie',

    // Marge proposée à la réception quand le prix de vente n'est pas saisi (parapharmacie : prix libre).
    'marge_defaut' => (float) env('OFFICINE_MARGE', 30),

    // TVA proposée par défaut sur les lots reçus (parapharmacie : 20 %).
    'tva_defaut' => (int) env('OFFICINE_TVA', env('OFFICINE_TYPE') === 'parapharmacie' ? 20 : 0),

    // Identité imprimée sur les relevés de délivrance et les bordereaux de tiers payant.
    'identite' => [
        'nom' => env('PHARMACY_NAME', env('APP_NAME', 'Pharmacie')),
        'pharmacien' => env('OFFICINE_PHARMACIEN'),
        'adresse' => env('OFFICINE_ADRESSE'),
        'tel' => env('OFFICINE_TEL'),
        'inpe' => env('OFFICINE_INPE'),
        'ice' => env('OFFICINE_ICE'),
    ],

    // Liaison avec Dwayno : client reconnu par sa carte ou son numéro, points (para), relevé mutuelle (pharmacie).
    'dwayno' => [
        'url' => rtrim((string) env('DWAYNO_URL', ''), '/'),
        'cle' => env('DWAYNO_CLE'),
        'timeout' => (int) env('DWAYNO_TIMEOUT', 5),
    ],
];
