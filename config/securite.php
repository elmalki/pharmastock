<?php

return [
    // Double authentification (code à 6 chiffres d'une application comme Google Authenticator).
    // Facultative par défaut (choix de l'utilisateur, 2026-12-29) : chacun l'active ou non depuis son profil.
    // DOUBLE_AUTH_OBLIGATOIRE=true la rend obligatoire pour ces rôles, sur le site et dans l'application du chef.
    'double_auth_obligatoire' => env('DOUBLE_AUTH_OBLIGATOIRE', false),
    'double_auth_roles' => ['Administrateur', 'Pharmacien'],

    // Journal de sécurité (connexions, échecs, double authentification, documents patients) : durée de conservation.
    'journal_jours' => (int) env('JOURNAL_SECURITE_JOURS', 365),
];
