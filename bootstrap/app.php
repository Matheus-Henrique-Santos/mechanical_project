<?php

use App\Exceptions\ApiErrorMessages;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\TraceRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every request (web, API, webhooks): continue the caller's trace or start one.
        $middleware->prepend(TraceRequests::class);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        // Every web request: a member deactivated while signed in loses the session on the next click.
        $middleware->appendToGroup('web', EnsureUserIsActive::class);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API clients always get JSON (401, 403, 404, 422, 429), whatever Accept header they send.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(
            fn (Response $response, Throwable $e, Request $request): Response => $request->is('api/*')
                ? ApiErrorMessages::translate($response, $e)
                : $response,
        );
    })->create();
