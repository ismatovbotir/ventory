<?php

use App\Http\Middleware\DevAutoLogin;
use App\Http\Middleware\EnsureCompanyApproved;
use App\Http\Middleware\EnsureCompanyUser;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserActive;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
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
        $middleware->alias([
            'approved' => EnsureCompanyApproved::class,
            'company' => EnsureCompanyUser::class,
            'role' => EnsureRole::class,
        ]);

        $middleware->api(append: [
            SetLocale::class,
        ]);

        $middleware->web(append: [
            SetLocale::class,
            DevAutoLogin::class,
            EnsureUserActive::class,
        ]);

        // Dev sign-in must run before the "auth" check on routes.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: DevAutoLogin::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API always answers in JSON (401 instead of a redirect to /login).
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
    })->create();
