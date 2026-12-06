<?php

/*
|--------------------------------------------------------------------------
| Reserved usernames (ADR-AO amendment, 2026-12-06)
|--------------------------------------------------------------------------
| A talent's username is the first URL segment of their profile
| (fama.so/{username}), so it must never collide with anything else that
| lives there. App\Support\ReservedUsernames reads this list; the profile
| editor refuses these (UpdateCoreProfileRequest) and the auto-slug hook on
| Talent never generates one. Compared case-insensitively.
|
| Keep it complete: tests/Feature/Talent/SettingsContentTest fails when a
| route's first segment is missing. Adding a word does NOT rename an existing
| talent — check production with the query in docs/decisions.md (ADR-AO).
*/

return [

    'reserved' => [
        // Locale codes (mcamara prefixes: /ar, and /en which redirects to the default).
        'en', 'ar',

        // First segment of every route (web, feed, auth, admin, api, crawler files).
        'admin', 'api', 'auth', 'brand', 'brands', 'comments', 'confirm-password', 'dashboard', 'design',
        'discover', 'docs', 'email', 'feed', 'follow', 'forgot-password', 'links', 'locations', 'login',
        'logout', 'mentions', 'notifications', 'password', 'posts', 'privacy-policy', 'profile', 'projects',
        'register', 'reset-password', 'sanctum', 'search', 'sitemaps', 'storage', 'talent', 'talents', 'up',
        'verify-email',

        // Crawler files without their extension (robots.txt, sitemap.xml, llms.txt).
        'robots', 'sitemap', 'llms',

        // Directories in public/ — the web server serves them before Laravel.
        'build', 'fama-front', 'fama-ui', 'images', 'vendor', 'favicon',
    ],
];
