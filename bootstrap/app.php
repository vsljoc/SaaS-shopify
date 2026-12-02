<?php

use App\Http\Middleware\EnsureCentralDomain;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['central' => EnsureCentralDomain::class]);
        $middleware->prependToPriorityList(\Illuminate\Session\Middleware\StartSession::class, EnsureCentralDomain::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
