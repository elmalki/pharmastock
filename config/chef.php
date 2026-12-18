<?php

// Application du chef (APK Lfarmaçien Chef, ancien nom PharmaStock Chef).
return [
    // Compte de service Firebase (JSON), déposé par l'utilisateur sur le serveur, hors git.
    // Sans ce fichier, les alertes restent visibles dans l'application mais ne partent pas en push.
    'fcm_compte' => env('CHEF_FCM_COMPTE', storage_path('app/prive/firebase-compte.json')),

    // Rôles autorisés à se connecter à l'application du chef.
    'roles' => ['Administrateur', 'Pharmacien'],
];
