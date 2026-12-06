<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends `Referrer-Policy: no-referrer` on pages whose URL carries a secret —
 * the password forgot/reset pages (the reset token is in the path) and the
 * email-verification pages (signed id/hash/signature). Defence in depth: the
 * browser then sends no Referer from these pages to any later request (fonts,
 * analytics, an outbound link), so a token can never leave in a referrer.
 * Applied per route (alias `no-referrer`); the site-wide policy is unchanged.
 */
class NoReferrer
{
    /**
     * Pass the request on, then forbid the browser from sending a referrer from the response's page.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
