<?php

use Mcamara\LaravelLocalization\LaravelLocalization;

/**
 * The Privacy Policy is public in both locales (Google's OAuth consent screen
 * links to it) and the shared footer links to it.
 *
 * English is the hidden default locale: the page lives at /privacy-policy and
 * /en/privacy-policy redirects there (mcamara's localizationRedirect — verified
 * live; in-process the redirect target is unreliable, so it is not asserted
 * here). /ar routes only exist when mcamara registers the `ar` prefix, which
 * it decides once per app boot from the request's first segment — or, with no
 * request (tests, route caching), from the ROUTING_LOCALE env — so the Arabic
 * case reboots the app with it set.
 */

/**
 * Reboot the test app with mcamara's routes registered for $locale (the env
 * is cleared after each test).
 */
function bootWithRoutingLocale(string $locale): void
{
    putenv(LaravelLocalization::ENV_ROUTE_KEY.'='.$locale);
    test()->refreshApplication();
}

afterEach(fn () => putenv(LaravelLocalization::ENV_ROUTE_KEY));

it('serves the English privacy policy to a guest, with the footer link', function () {
    $this->get('/privacy-policy')
        ->assertOk()
        ->assertSee('dir="ltr"', false)
        ->assertSee('Privacy Policy')
        ->assertSee('Google API Services User Data Policy')
        ->assertSee('support@fama.so')
        ->assertSee('class="fx-foot-link"', false)
        // Google Analytics: a listed provider, its cookies, consent-only, how to change the choice
        ->assertSee('<strong>Google Analytics</strong>', false)
        ->assertSee('<section id="cookies">', false)
        ->assertSee('<bdi>_ga</bdi>', false)
        ->assertSee('only after you choose “Accept”')
        ->assertSee('“Cookie settings”');

    $this->assertGuest('talent');
});

it('serves /ar/privacy-policy to a guest, in Arabic and RTL', function () {
    bootWithRoutingLocale('ar');

    $this->get('/ar/privacy-policy')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('سياسة الخصوصية')
        ->assertSee('support@fama.so')
        ->assertSee('<strong>Google Analytics</strong>', false)
        ->assertSee('<section id="cookies">', false)
        ->assertSee('لا نضعها إلا بعد اختيارك «قبول»')
        ->assertSee('«إعدادات ملفات تعريف الارتباط»');
});
