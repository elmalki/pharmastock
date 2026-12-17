<?php

return [
    // Double authentification (code à 6 chiffres d'une application comme Google Authenticator)
    // obligatoire pour ces rôles, sur le site et dans l'application du chef. Le compte de démo en est dispensé.
    'double_auth_obligatoire' => env('DOUBLE_AUTH_OBLIGATOIRE', true),
    'double_auth_roles' => ['Administrateur', 'Pharmacien'],

    // Journal de sécurité (connexions, échecs, double authentification, documents patients) : durée de conservation.
    'journal_jours' => (int) env('JOURNAL_SECURITE_JOURS', 365),
];
