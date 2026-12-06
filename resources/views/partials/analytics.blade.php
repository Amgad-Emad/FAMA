{{--
    Google Analytics 4 with Consent Mode v2 — printed in <head> by <x-fama.layout> ONLY when
    App\Support\Analytics::enabled($seo) (production + a Measurement ID, never admin/staff/embeds
    or a noindex page — decided once in the layout).

    Consent first: every storage type defaults to DENIED before anything else runs. gtag.js itself
    is NOT loaded here — public/fama-ui/js/consent.js loads it only after the visitor accepts (now
    or on an earlier visit), then grants analytics_storage. Ads storage, ad user data and ad
    personalisation stay denied always (Fama runs no ads). Sent: page views (page_location without the
    query) + the property's Enhanced Measurement (scrolls, outbound clicks, file downloads, video
    engagement — README "Google Analytics property checklist"). No user ID, no name or email, no custom
    events, Google signals off.
--}}
@php($gaId = \App\Support\Analytics::id())
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){ dataLayer.push(arguments); }
    gtag('consent', 'default', {
        analytics_storage: 'denied',
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
    });
    gtag('set', 'ads_data_redaction', true);
    window.famaAnalytics = { id: @js($gaId) };
</script>
<link rel="stylesheet" href="{{ \App\Support\FamaAsset::url('fama-ui/css/consent.css') }}">
<script src="{{ \App\Support\FamaAsset::url('fama-ui/js/consent.js') }}" defer></script>
