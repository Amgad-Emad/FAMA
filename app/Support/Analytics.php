<?php

namespace App\Support;

/**
 * Google Analytics 4 — THE switch for whether a page carries GA and the
 * cookie banner (one rule, so the two can never disagree: no GA, nothing to
 * consent to, no banner).
 *
 * On only when ALL hold:
 *  - a Measurement ID is set (`services.google_analytics.id`);
 *  - the app runs in production (local and staging copies never report);
 *  - the page is a PUBLIC page — `Seo::isPublicRoute()`, the same allowlist
 *    that decides indexing (`seo.indexable_routes`, minus ?preview / ?visitor).
 *    So never auth pages (login, register, password.*, verification.*),
 *    talent.*, notifications.*, admin.* or anything else not allowlisted;
 *  - the page itself did not ask for noindex (`Seo::isNoindex()` — the
 *    not-live page, an owner viewing their own private profile, draft and
 *    link-only projects): what search must not see, GA does not count;
 *  - the viewer is not signed-in staff (internal traffic);
 *  - the page is not an embedded preview (`?embed` — the onboarding iframe of
 *    the talent's own profile; `?staff_preview` — moderation's View panel).
 *
 * Data sent: page views (page_location WITHOUT the query string —
 * public/fama-ui/js/consent.js) plus what the GA property's Enhanced
 * Measurement collects: scrolls, outbound clicks, file downloads and video
 * engagement (site search and form interactions are OFF — README "Google
 * Analytics property checklist"). No user ID, no name or email, no custom events.
 * <x-fama.layout> computes the decision ONCE (with the page's Seo) and hands it
 * to the head script, the banner and the footer's "Cookie settings" link.
 * Consent: partials/analytics sets Consent Mode v2 to denied and gtag.js loads
 * only once the visitor has accepted.
 */
final class Analytics
{
    /**
     * The GA4 Measurement ID, or null when none is configured.
     */
    public static function id(): ?string
    {
        $id = trim((string) config('services.google_analytics.id'));

        return $id === '' ? null : $id;
    }

    /**
     * Whether the current page loads Google Analytics and shows the banner.
     * `$seo` is the page's metadata: a page that asked for noindex is never counted.
     */
    public static function enabled(?Seo $seo = null): bool
    {
        if (self::id() === null || ! app()->environment('production')) {
            return false;
        }

        if (! Seo::isPublicRoute() || $seo?->isNoindex() || auth('admin')->check()) {
            return false;
        }

        $request = request();

        return ! $request->boolean('embed') && ! $request->boolean('staff_preview');
    }
}
