<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Derrière le Caddy du VPS (port lié à 127.0.0.1 seulement) : HTTPS et vraie adresse IP du visiteur.
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\PasDIndexation::class);
        $middleware->append(\App\Http\Middleware\EnTetesSecurite::class);
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\SessionDemo::class,
            \App\Http\Middleware\DoubleAuthObligatoire::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            // Les appels JSON (axios, application du chef) gardent leur réponse JSON.
            if (!app()->environment(['local', 'testing']) && !$request->expectsJson() && !$request->is('api/*') && in_array($response->getStatusCode(), [500, 503, 404, 403])) {
                return Inertia::render('Errors/404', ['status' => $response->getStatusCode()])
                    ->toResponse($request)
                    ->setStatusCode($response->getStatusCode());
            } elseif ($response->getStatusCode() === 419) {
                return back()->with([
                    'message' => 'The page expired, please try again.',
                ]);
            }
            return $response;
        });
    })->create();
