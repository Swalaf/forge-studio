<?php

use App\Http\Middleware\CaptureAffiliateReferral;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\TrackVisit;
use App\Support\TrafficSource;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/admin.php'));
            Route::middleware('web')->group(base_path('routes/author.php'));
            Route::middleware('web')->group(base_path('routes/account.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
        $middleware->web(append: [CaptureAffiliateReferral::class, TrackVisit::class]);
        // Runs around the sign-in check so guests sent to login still count, with their campaign.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: TrackVisit::class);
        // Set by the cookie banner in the browser, so it arrives unencrypted.
        $middleware->encryptCookies(except: [TrafficSource::CONSENT_COOKIE]);
        // Unsubscribe links are signed, and mail apps post to them directly.
        // Payment providers post here server-to-server with no CSRF token;
        // each controller verifies the provider's signature instead.
        $middleware->validateCsrfTokens(except: ['webhooks/*', 'unsubscribe']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
