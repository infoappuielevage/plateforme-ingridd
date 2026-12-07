<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Corrige tout texte mal encodé reçu du navigateur avant qu'il
        // n'atteigne les contrôleurs/composants Livewire — voir
        // App\Http\Middleware\CorrigerEncodageRequete pour le détail
        // (repris tel quel d'ingridd-platform : ce correctif est générique,
        // pas spécifique au domaine des soutenances).
        // Cookie de contournement de la maintenance : lu AVANT le
        // déchiffrement des cookies (middleware global de maintenance), il ne
        // doit donc pas être chiffré. Il est déjà signé par Laravel avec le
        // secret de la maintenance. Utilisé par SauvegardeController::
        // restaurer() pour laisser l'administrateur suivre la restauration.
        $middleware->encryptCookies(except: ['laravel_maintenance']);

        $middleware->web(append: [
            \App\Http\Middleware\CorrigerEncodageRequete::class,
            // Doit tourner sur CHAQUE requête (pas seulement les routes
            // gestion.* protégées par 'auth') : voir le docblock de
            // RejeterUtilisateurBloque pour pourquoi — manquait ici, ce qui
            // laissait un compte bloqué EN COURS DE SESSION continuer de
            // fonctionner jusqu'à sa prochaine tentative de connexion
            // volontaire.
            \App\Http\Middleware\RejeterUtilisateurBloque::class,
            // Verrouillage de menu (demande explicite du client) — voir le
            // docblock de App\Http\Middleware\VerifierMenuNonVerrouille pour
            // pourquoi il est posé ici une seule fois plutôt que répété sur
            // chaque groupe de routes gestion.* de routes/web.php.
            \App\Http\Middleware\VerifierMenuNonVerrouille::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
