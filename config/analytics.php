<?php

/*
 * Profile visit analytics (ADR-AV) — who visits a talent's public profile, from
 * where. Read by App\Support\VisitSource, App\Listeners\RecordProfileVisit and
 * App\Services\TalentVisitStatsService.
 */
return [
    // Record a row per public-profile visit (off = only the old daily counter runs).
    'enabled' => env('ANALYTICS_ENABLED', true),

    // The header carrying the visitor's country (ISO 3166-1 alpha-2). Cloudflare sends
    // CF-IPCountry for free; behind another proxy, point this at its geo header.
    'country_header' => env('ANALYTICS_COUNTRY_HEADER', 'CF-IPCountry'),

    // Raw visit rows older than this are deleted by `analytics:prune-visits` (daily).
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 730),
];
