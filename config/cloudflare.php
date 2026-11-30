<?php

/*
|--------------------------------------------------------------------------
| Cloudflare edge ranges (trusted proxies)
|--------------------------------------------------------------------------
|
| Production sits behind Cloudflare, so the TCP peer is a Cloudflare edge
| server, not the visitor. bootstrap/app.php trusts ONLY these ranges to set
| X-Forwarded-For, so $request->ip() is the real visitor (rate limiters,
| logs, session ip_address). A request from any other address keeps its own
| REMOTE_ADDR — a spoofed X-Forwarded-For is ignored. If nginx already
| rewrites REMOTE_ADDR to the visitor (real_ip), no range matches and
| REMOTE_ADDR is used as is.
|
| Published at https://www.cloudflare.com/ips-v4 and /ips-v6 (copied
| 2026-11-30). Refresh: README → "Deploy notes" → Cloudflare ranges.
|
| Plain array, no env(): bootstrap/app.php reads this file directly because
| the middleware is configured before the config repository is loaded.
|
*/

return [

    'ipv4' => [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
    ],

    'ipv6' => [
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ],

];
