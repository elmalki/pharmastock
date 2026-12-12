<?php

/*
 * Démo depuis kmt-service.com : le visiteur entre avec un code (jeton valable 12 h) vérifié par le service
 * de codes du site, puis il est connecté au compte de démonstration (données fictives).
 * Seule l'activité de ces sessions est journalisée (chemin, nom de route, verbe, résultat), jamais le contenu.
 */
return [
    'service' => rtrim((string) env('DEMO_SERVICE', 'https://kmt-service.com'), '/'),
    'cle' => env('DEMO_CLE_APP'),
    'app' => env('DEMO_APP', 'pharmastock'),
    // Compte utilisé pour les visiteurs (un compte « Pharmacien » de démonstration, pas l'administrateur).
    'email' => env('DEMO_EMAIL', 'amina.benali@pharma.ma'),
    'retour' => 'https://kmt-service.com/demo/',
];
