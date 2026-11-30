{{-- The fama-ui footer: logo + copyright line + the Privacy Policy link (Google's
     OAuth consent screen checks it is reachable from the homepage). --}}
<footer class="fx-foot">
    <div class="fx-wrap"><div class="fx-in">
        <img src="{{ asset('fama-ui/img/fama-logo-tight.svg') }}" alt="Fama">
        <span>© {{ now()->year }} {{ __('Fama') }}. {{ __('Where creative talent gets seen.') }}</span>
        <x-privacy-link class="fx-foot-link" />
    </div></div>
</footer>
