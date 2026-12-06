{{--
    The cookie banner (EN/AR, RTL via logical CSS) — rendered by <x-fama.layout> only where Google
    Analytics runs: `enabled` is the layout's one App\Support\Analytics::enabled($seo) decision
    (no analytics, nothing to consent to, no banner).
    Starts hidden; public/fama-ui/js/consent.js shows it while the visitor has not chosen, and the
    footer's "Cookie settings" button reopens it. Accept and Decline carry equal weight on purpose.
--}}
@props(['enabled' => false])
@if ($enabled)
    <section class="fx-consent" id="fama-consent" aria-labelledby="fama-consent-title" hidden>
        <p class="fx-consent-text">
            <strong id="fama-consent-title">{{ __('Cookies on Fama') }}</strong>
            {{ __('With your permission, we use Google Analytics cookies to count visits and see which pages are useful. They are only set if you accept.') }}
            <a href="{{ route('privacy') }}#cookies">{{ __('Privacy Policy') }}</a>
        </p>
        <div class="fx-consent-acts">
            <button type="button" class="btn btn-2" data-consent="denied">{{ __('Decline') }}</button>
            <button type="button" class="btn btn-2" data-consent="granted">{{ __('Accept') }}</button>
        </div>
    </section>
@endif
