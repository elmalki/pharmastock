<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Application privée (caisse, dossiers, cartes clients) : aucun moteur de recherche ne doit indexer ses pages.
 * Complète public/robots.txt (Disallow: /), qui n'empêche pas l'indexation d'une adresse trouvée ailleurs.
 */
class PasDIndexation
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
