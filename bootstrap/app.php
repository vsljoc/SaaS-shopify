<?php

use App\Http\Middleware\EnsureCentralDomain;
use App\Services\StorefrontContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['central' => EnsureCentralDomain::class, 'session.readonly' => \App\Http\Middleware\ReadOnlySession::class,
            'throttle' => \App\Http\Middleware\ThrottlePerRoute::class]);
        // Tools the platform owner switched off stop answering (App\Platform\ToolCatalog).
        $middleware->appendToGroup('web', \App\Http\Middleware\BlockSwitchedOffTools::class);
        // "Would you accept these answers?": forms ask before they save, and nothing is saved by asking.
        $middleware->appendToGroup('web', \App\Http\Middleware\CheckBeforeSaving::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ForgetAttention::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\StopLockedAccounts::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\RequireTwoStep::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\AuditTrail::class);
        $middleware->append(\App\Http\Middleware\ReportSuspiciousResponses::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->prependToPriorityList(\Illuminate\Session\Middleware\StartSession::class, EnsureCentralDomain::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['api_key', 'secret', 'client_secret', 'code', 'refresh_token', 'admin_token']);
        $exceptions->report(function (\Throwable $error): void {
            rescue(fn () => app(\App\Support\AdminSecurityAlerts::class)->report($error));
        });
        // A 404 inside a published online store renders in the store's own style;
        // anywhere else the callback returns null and the platform errors/404 renders.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => app(StorefrontContext::class)->notFoundResponse($request));
    })->create();
