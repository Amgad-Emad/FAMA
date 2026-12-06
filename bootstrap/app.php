<?php

use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureTalentSessionIsCurrent;
use App\Http\Middleware\NoReferrer;
use App\Http\Middleware\RequireActor;
use App\Http\Middleware\ResolveActor;
use App\Http\Middleware\RobotsTag;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath;
use Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\ModelStates\Exceptions\CouldNotPerformTransition;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Guests in the admin area go to the staff login; everyone else to the
        // public role-aware login. Matched on the first path segment (or the
        // second, after a 2-letter locale prefix) so a public slug that happens
        // to contain "admin" can never be misrouted.
        $middleware->redirectGuestsTo(function (Request $request) {
            $segments = $request->segments();
            $first = $segments[0] ?? null;
            $isAdminArea = $first === 'admin'
                || (is_string($first) && strlen($first) === 2 && ($segments[1] ?? null) === 'admin');

            return $isAdminArea ? route('admin.login') : route('login');
        });

        // Real client IP behind Cloudflare: trust X-Forwarded-For ONLY from
        // Cloudflare's published edge ranges (config/cloudflare.php — read
        // directly, the config repository isn't loaded yet). Any other peer
        // keeps its own REMOTE_ADDR, so a spoofed header is ignored; if nginx
        // already set real_ip, no range matches and REMOTE_ADDR is used.
        $cloudflare = require __DIR__.'/../config/cloudflare.php';
        $middleware->trustProxies(
            at: [...$cloudflare['ipv4'], ...$cloudflare['ipv6']],
            headers: Request::HEADER_X_FORWARDED_FOR,
        );

        // Search: every web response that must stay out of search says so in a
        // header too (ADR-AO, App\Support\Seo::requestIndexable()).
        $middleware->appendToGroup('web', RobotsTag::class);

        // A talent password reset/change ends that talent's OTHER sessions on
        // every web route, not only /talent/* (ADR-AS). Talent guard only —
        // admin and brand sessions are never checked.
        $middleware->appendToGroup('web', EnsureTalentSessionIsCurrent::class);

        // mcamara/laravel-localization route middleware aliases (the package
        // does not register them itself). Applied to the locale route group in
        // routes/web.php.
        $middleware->alias([
            'localize' => LaravelLocalizationRoutes::class,
            'localizationRedirect' => LaravelLocalizationRedirectFilter::class,
            'localeSessionRedirect' => LocaleSessionRedirect::class,
            'localeCookieRedirect' => LocaleCookieRedirect::class,
            'localeViewPath' => LaravelLocalizationViewPath::class,
            // Feed actor resolution (ADR-F8): resolve never rejects (guests
            // read everything); require guards write routes with the
            // 401-with-intent envelope.
            'resolve.actor' => ResolveActor::class,
            'require.actor' => RequireActor::class,
            // Release feature flags (config/features.php) — a disabled area 404s.
            'feature' => EnsureFeature::class,
            // Referrer-Policy: no-referrer on pages whose URL carries a token
            // (password forgot/reset, email verification) — defence in depth.
            'no-referrer' => NoReferrer::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Render errors as JSON for the API and for any Ajax request that asks
        // for JSON (the http.js wrapper sets Accept: application/json).
        $wantsJson = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($wantsJson);

        // Validation errors -> the standard envelope with the field error bag,
        // so http.js can surface them without a page reload.
        $exceptions->render(function (ValidationException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(
                    message: $e->getMessage(),
                    errors: $e->errors(),
                    status: $e->status,
                );
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(message: $e->getMessage(), status: 401);
            }
        });

        // Rate limits (feed-spec §12) answer with a friendly envelope, not a
        // bare "Too Many Attempts.".
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(
                    message: __('Slow down a little — please try again in a moment.'),
                    status: 429,
                );
            }
        });

        // Domain-rule violations from the service layer (e.g. ineligible block,
        // duplicate profession) surface as 422 envelopes.
        $exceptions->render(function (InvalidArgumentException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(message: $e->getMessage(), status: 422);
            }
        });

        // Illegal state-machine transition (e.g. publishing from an invalid state).
        $exceptions->render(function (CouldNotPerformTransition $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(message: $e->getMessage(), status: 422);
            }
        });
    })->create();
