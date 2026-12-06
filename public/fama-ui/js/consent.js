/*
 * Cookie consent for Google Analytics (Consent Mode v2) — loaded only where
 * App\Support\Analytics::enabled(); partials/analytics has already set every
 * consent type to "denied" and defined gtag().
 *
 * - No choice yet  → show the banner; GA stays unloaded.
 * - "granted"      → grant analytics_storage, then load gtag.js and send the page view
 *                    (page_location = origin + path: query strings never reach Google;
 *                    page_referrer = the referring site's ORIGIN only — never its path or
 *                    query, so a reset or verify token in a referring URL can't leak. Both
 *                    are also gtag('set') so every later hit — Enhanced Measurement events
 *                    after the feed rewrites its query with replaceState — reuses them; the
 *                    feed never changes the PATH in place, so no history listener is needed).
 * - "denied"       → nothing loads; any _ga cookies from an earlier "Accept" are removed.
 * The choice lives in localStorage (try/catch — private modes may refuse; then the
 * banner simply asks again next page). [data-consent-open] (footer) reopens it.
 * After a choice, focus returns to where it was before the banner (e.g. the footer's
 * "Cookie settings"); on a first visit with nothing focused before, it moves to the
 * page start (<main id="page">, else the first focusable element after the banner),
 * without scrolling, so keyboard users are never stranded.
 * While the banner shows, <body> carries .fx-consent-shown (consent.css lifts the
 * floating buttons above it so they never cover Accept / Decline).
 */
(function () {
    'use strict';

    var KEY = 'fama-analytics-consent';
    var cfg = window.famaAnalytics || {};
    var loaded = false;
    var previousFocus = null;

    function read() {
        try { return window.localStorage.getItem(KEY); } catch (e) { return null; }
    }

    function write(value) {
        try { window.localStorage.setItem(KEY, value); } catch (e) { /* storage refused: ask again next time */ }
    }

    function banner() { return document.getElementById('fama-consent'); }

    /** Sent as page_referrer when a referrer exists but yields no origin — so gtag never falls back to the raw one. */
    var NO_REFERRER = '(not set)';

    /**
     * The referrer cut down to an origin: this site's origin for an internal
     * referrer, the referring site's origin for an external one. A non-special
     * scheme (android-app://com.google.android.gm/ — URL.origin is "null") gives
     * protocol + '//' + host. Null when there is no referrer; NO_REFERRER when
     * there is one that can't be reduced. Paths and queries never reach Google.
     */
    function cleanReferrer() {
        if (!document.referrer) { return null; }
        try {
            var url = new URL(document.referrer);
            var origin = url.origin;
            if (!origin || origin === 'null') {
                return url.host ? url.protocol + '//' + url.host : NO_REFERRER;
            }
            return origin === window.location.origin ? window.location.origin : origin;
        } catch (e) {
            return NO_REFERRER;
        }
    }

    /** Grant analytics storage, then load gtag.js once and send this page's view. */
    function start() {
        if (loaded || !cfg.id || typeof window.gtag !== 'function') { return; }
        loaded = true;
        window.gtag('consent', 'update', { analytics_storage: 'granted' });
        window.gtag('js', new Date());
        var page = { page_location: window.location.origin + window.location.pathname };
        var referrer = cleanReferrer();
        if (referrer) { page.page_referrer = referrer; }
        // 'set' first: every later hit on this page (scrolls, outbound clicks, …) reuses the cleaned values.
        window.gtag('set', page);
        var config = {
            page_location: page.page_location,
            allow_google_signals: false,
            allow_ad_personalization_signals: false,
        };
        if (referrer) { config.page_referrer = referrer; }
        window.gtag('config', cfg.id, config);
        var s = document.createElement('script');
        s.async = true;
        s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(cfg.id);
        document.head.appendChild(s);
    }

    /** Withdraw consent and remove GA's cookies on this host and its parent domains. */
    function stop() {
        if (typeof window.gtag === 'function') { window.gtag('consent', 'update', { analytics_storage: 'denied' }); }
        var host = window.location.hostname.split('.');
        document.cookie.split(';').forEach(function (pair) {
            var name = pair.split('=')[0].trim();
            if (!/^_ga/.test(name)) { return; }
            for (var i = 0; i < host.length; i++) {
                var domain = host.slice(i).join('.');
                document.cookie = name + '=; Max-Age=0; path=/; domain=' + domain;
                document.cookie = name + '=; Max-Age=0; path=/; domain=.' + domain;
            }
            document.cookie = name + '=; Max-Age=0; path=/';
        });
    }

    function show() {
        var el = banner();
        if (!el) { return; }
        var active = document.activeElement;
        previousFocus = active && active !== document.body && !el.contains(active) ? active : null;
        el.hidden = false;
        document.body.classList.add('fx-consent-shown');
        measure();
    }

    /** Publish the banner's height as --fx-consent-h so consent.css can lift .fab above it. */
    function measure() {
        var el = banner();
        if (!el || el.hidden) { return; }
        document.body.style.setProperty('--fx-consent-h', el.offsetHeight + 'px');
    }

    /**
     * The page start for a first-visit choice: <main id="page"> (made focusable
     * with tabindex="-1" if it isn't), else the first focusable element after the banner.
     */
    function pageStart() {
        var main = document.getElementById('page');
        if (main) {
            if (!main.hasAttribute('tabindex')) { main.setAttribute('tabindex', '-1'); }
            return main;
        }
        var el = banner();
        var focusable = document.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
        for (var i = 0; i < focusable.length; i++) {
            var node = focusable[i];
            if (el && (el.contains(node) || !(el.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING))) { continue; }
            if (node.offsetParent !== null) { return node; }
        }
        return null;
    }

    /** Give focus back: the element focused before the banner, else the page start. */
    function restoreFocus() {
        var target = previousFocus && document.contains(previousFocus) ? previousFocus : pageStart();
        previousFocus = null;
        if (target && typeof target.focus === 'function') { target.focus({ preventScroll: true }); }
    }

    function hide() {
        var el = banner();
        if (el) { el.hidden = true; }
        document.body.classList.remove('fx-consent-shown');
        document.body.style.removeProperty('--fx-consent-h');
    }

    function choose(value) {
        write(value);
        hide();
        restoreFocus();
        if (value === 'granted') { start(); } else { stop(); if (loaded) { window.location.reload(); } }
    }

    function init() {
        var choice = read();
        if (choice === 'granted') { start(); } else if (choice !== 'denied') { show(); }
        // Keep --fx-consent-h current as the banner reflows (text wrap, font load, zoom).
        var el = banner();
        if (el && typeof window.ResizeObserver === 'function') {
            new window.ResizeObserver(measure).observe(el);
        } else {
            window.addEventListener('resize', measure);
        }

        document.addEventListener('click', function (e) {
            var pick = e.target.closest('[data-consent]');
            if (pick && banner() && banner().contains(pick)) { choose(pick.getAttribute('data-consent')); return; }
            var opener = e.target.closest('[data-consent-open]');
            if (opener) {
                e.preventDefault();
                show();
                if (!previousFocus) { previousFocus = opener; }
                var first = banner() && banner().querySelector('[data-consent]');
                if (first) { first.focus(); }
            }
        });
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
