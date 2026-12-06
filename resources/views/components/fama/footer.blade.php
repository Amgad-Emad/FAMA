{{-- The fama-ui footer: logo + copyright line + the Privacy Policy link (Google's
     OAuth consent screen checks it is reachable from the homepage) + "Cookie settings"
     (reopens the banner; only where Google Analytics runs — `analytics` is the layout's one
     App\Support\Analytics::enabled($seo) decision). --}}
@props(['analytics' => false])
<footer class="fx-foot">
    <div class="fx-wrap"><div class="fx-in">
        <img src="{{ asset('fama-ui/img/fama-logo-tight.svg') }}" alt="Fama">
        <span>© {{ now()->year }} {{ __('Fama') }}. {{ __('Where creative talent gets seen.') }}</span>
        <span class="fx-foot-links">
            <x-privacy-link class="fx-foot-link" />
            @if ($analytics)
                <button type="button" class="fx-foot-link fx-consent-open" data-consent-open>{{ __('Cookie settings') }}</button>
            @endif
        </span>
    </div></div>
</footer>
