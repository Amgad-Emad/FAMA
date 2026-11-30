<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a talent's OTHER sessions after a password reset/change, on EVERY web
 * route (ADR-AS) — feed, posts, comments, likes, follows, notifications,
 * recognise, profile preview and /talent/*. It is Laravel's AuthenticateSession
 * logic pinned to the TALENT guard (the stock middleware only checks the
 * request's default guard, which is `admin` outside the talent group), so it
 * sits in the whole `web` group and replaces the old /talent-only
 * `auth.session`. Admin and brand sessions are never touched.
 *
 * The session keeps `password_hash_talent` (stored on Login by
 * ResetTalentSessionPasswordHash, or here on the first request). On a mismatch
 * the talent is signed out and the session invalidated: 401 for JSON/Ajax, a
 * redirect to login otherwise. A Google-only talent (no password) is skipped —
 * setting a FIRST password therefore does not end other (Google-proven)
 * sessions; changing an existing one does.
 */
class EnsureTalentSessionIsCurrent
{
    /** The session key holding the signed-in talent's password hash. */
    public const KEY = 'password_hash_talent';

    /**
     * Compare the session's stored hash with the talent's current password;
     * after the request, store the current hash (so the device that just
     * changed the password stays signed in).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('talent');

        if (! $request->hasSession() || ! $guard instanceof SessionGuard || ! $guard->check()) {
            return $next($request);
        }

        $password = $guard->user()->getAuthPassword();

        if (filled($password)) {
            // A remember-me login: the cookie carries the password hash it was issued with.
            if ($guard->viaRemember()) {
                $fromCookie = explode('|', (string) $request->cookies->get($guard->getRecallerName()))[2] ?? null;

                if (! $fromCookie || ! hash_equals($guard->hashPasswordForCookie($password), $fromCookie)) {
                    $this->logout($request, $guard);
                }
            }

            $stored = $request->session()->get(self::KEY);

            if ($stored !== null && ! hash_equals($guard->hashPasswordForCookie($password), (string) $stored)) {
                $this->logout($request, $guard);
            }
        }

        return tap($next($request), function () use ($request, $guard): void {
            $talent = $guard->user();
            $password = $talent?->getAuthPassword();

            if (filled($password)) {
                $request->session()->put(self::KEY, $guard->hashPasswordForCookie($password));
            }
        });
    }

    /**
     * Sign the talent out of this device, invalidate the session and stop the
     * request (the exception handler answers 401 JSON or redirects to login).
     *
     * @throws AuthenticationException
     */
    private function logout(Request $request, SessionGuard $guard): never
    {
        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        throw new AuthenticationException('Unauthenticated.', ['talent'], $request->expectsJson() ? null : route('login'));
    }
}
