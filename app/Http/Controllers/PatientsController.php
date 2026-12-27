<?php

namespace App\Http\Controllers;

use App\Services\Dwayno;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Menu « Patients » : ouvre Lfarmaçien Patients avec le compte de la personne connectée. */
class PatientsController extends Controller
{
    public function __invoke(Request $request, Dwayno $dwayno): Response
    {
        if (! $dwayno->actif()) {
            return Inertia::render('Patients/Erreur', [
                'message' => "Lfarmaçien Patients n'est pas encore activé pour votre pharmacie. Contactez KMT pour l'activer.",
            ])->toResponse($request);
        }

        [$url, $erreur] = $dwayno->lienConnexion($request->user(), route('dashboard'));

        return $url
            ? Inertia::location($url)
            : Inertia::render('Patients/Erreur', ['message' => $erreur])->toResponse($request);
    }
}
