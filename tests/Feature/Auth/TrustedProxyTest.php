<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Behind Cloudflare the TCP peer is an edge server. X-Forwarded-For is trusted
 * ONLY from Cloudflare's published ranges (config/cloudflare.php), so the rate
 * limiters, logs and session see the real visitor and a spoofed header from
 * anywhere else is ignored.
 */
beforeEach(function () {
    Route::get('/_test/ip', fn (Request $request) => $request->ip());
});

it('uses the forwarded client IP when the request comes from Cloudflare', function (string $edge) {
    $this->withServerVariables(['REMOTE_ADDR' => $edge])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->get('/_test/ip')
        ->assertOk()
        ->assertSeeText('203.0.113.7');
})->with(['IPv4 edge' => '173.245.48.10', 'IPv6 edge' => '2606:4700::1']);

it('keeps its own IP when a non-Cloudflare peer spoofs X-Forwarded-For', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->get('/_test/ip')
        ->assertOk()
        ->assertSeeText('198.51.100.20');
});

it('uses REMOTE_ADDR when nginx already set the real visitor IP', function () {
    // nginx real_ip rewrote REMOTE_ADDR to the visitor; the header still arrives.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->get('/_test/ip')
        ->assertOk()
        ->assertSeeText('203.0.113.7');
});
