<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Trust forwarded headers from the terminating proxy (Laravel Cloud's
        // load balancer, local ngrok, etc.). Without this, asset and Inertia
        // URLs are generated as http:// on an https:// page — the browser then
        // blocks them as mixed content, so login/logout and navigation appear
        // to do nothing until a hard refresh. Laravel Cloud's docs require
        // trusting all proxies; see "Application not generating HTTPS links".
        $middleware->trustProxies(at: '*');

        $middleware->alias(['admin' => EnsureUserIsAdmin::class]);

        // Pixelforge can't send a CSRF token; webhooks are verified by signature instead.
        $middleware->validateCsrfTokens(except: ['webhooks/pixelforge']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
