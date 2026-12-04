<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [\App\Http\Middleware\AccountSession::class]);
        $middleware->alias([
            'twofactor' => \App\Http\Middleware\RequireTwoFactor::class,
            'role' => \App\Http\Middleware\RequireRole::class,
        ]);
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Geef een handtekening bij een validatiefout niet mee aan de sessie.
        $exceptions->dontFlash(['signature_data']);
    })->create();
