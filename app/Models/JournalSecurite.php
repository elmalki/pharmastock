<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalSecurite extends Model
{
    protected $table = 'journal_securite';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['details' => 'array', 'created_at' => 'datetime'];

    public const LIBELLES = [
        'connexion' => 'Connexion',
        'connexion_echec' => 'Échec de connexion',
        'blocage' => 'Trop d\'essais : connexion bloquée',
        'deconnexion' => 'Déconnexion',
        'double_auth_activee' => 'Double authentification activée',
        'double_auth_desactivee' => 'Double authentification désactivée',
        'double_auth_echec' => 'Code de double authentification faux',
        'codes_recuperation' => 'Codes de récupération régénérés',
        'mot_de_passe' => 'Mot de passe changé',
        'app_chef' => 'Connexion à l\'application du chef',
        'app_chef_echec' => 'Échec de connexion à l\'application du chef',
        'document' => 'Document patient produit',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Note un événement ; ne fait jamais échouer la requête. */
    public static function noter(string $evenement, array $details = [], ?int $userId = null): void
    {
        try {
            $req = request();
            static::create([
                'user_id' => $userId ?? auth()->id(),
                'evenement' => $evenement,
                'ip' => $req?->ip(),
                'appareil' => mb_substr((string) $req?->userAgent(), 0, 255) ?: null,
                'details' => $details ?: null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
