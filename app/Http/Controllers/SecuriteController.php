<?php

namespace App\Http\Controllers;

use App\Models\JournalSecurite;
use App\Models\User;
use App\Support\Securite;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** État de la sécurité de l'officine : double authentification des comptes, chiffrement, journal. */
class SecuriteController extends Controller
{
    public function index(Request $request)
    {
        $moi = $request->user();
        abort_unless($moi->id === 1 || $moi->hasAnyRole(['Administrateur', 'Pharmacien']), 403);

        $evenement = $request->query('evenement');
        $journal = JournalSecurite::with('user:id,name')
            ->when($evenement && isset(JournalSecurite::LIBELLES[$evenement]), fn ($q) => $q->where('evenement', $evenement))
            ->latest('id')->limit(300)->get()
            ->map(fn ($j) => [
                'id' => $j->id,
                'evenement' => $j->evenement,
                'libelle' => JournalSecurite::LIBELLES[$j->evenement] ?? $j->evenement,
                'user' => $j->user?->name,
                'ip' => $j->ip,
                'appareil' => $this->appareil($j->appareil),
                'details' => $j->details,
                'date' => $j->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Securite/Index', [
            'comptes' => User::with('roles:id,name')->orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id,
                'nom' => $u->name,
                'email' => $u->email,
                'role' => $u->roles->pluck('name')->join(', '),
                'double_auth' => (bool) $u->two_factor_confirmed_at,
                'exigee' => Securite::doubleAuthExigee($u),
            ]),
            'journal' => $journal,
            'libelles' => JournalSecurite::LIBELLES,
            'filtre' => $evenement,
            'echecs24h' => JournalSecurite::whereIn('evenement', ['connexion_echec', 'double_auth_echec', 'app_chef_echec', 'blocage'])
                ->where('created_at', '>=', now()->subDay())->count(),
            'regles' => [
                'double_auth_obligatoire' => (bool) config('securite.double_auth_obligatoire'),
                'journal_jours' => config('securite.journal_jours'),
                'https' => $request->secure(),
                'session_chiffree' => (bool) config('session.encrypt'),
            ],
        ]);
    }

    private function appareil(?string $ua): ?string
    {
        if (! $ua) {
            return null;
        }
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };
        $nav = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => null,
        };

        return trim(($nav ?? '').($os ? ' · '.$os : ''), ' ·') ?: mb_substr($ua, 0, 40);
    }
}
