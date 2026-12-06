{{--
    Privacy Policy — public, no login, both locales (/privacy-policy and
    /ar/privacy-policy, RTL from the layout). Google's OAuth consent screen
    points here, so it must stay reachable without a session and linked from
    the footer. The document body is one partial PER LOCALE
    (legal/privacy/{en,ar}) — a legal text reads as a whole, so it is not split
    into __() keys. Both versions must say the same thing: edit them together
    and move App\Support\PrivacyPolicy::UPDATED when either changes (the
    sitemap's <lastmod> reads it too).
--}}
@php
    $updated = \App\Support\PrivacyPolicy::updatedAt();
    $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
@endphp
<x-fama.layout :title="__('Privacy Policy')" :css="['pages/legal']"
               :seo="\App\Support\Seo::make()->description(__('How Fama collects, uses, stores and shares your information, including data from Google Sign-In.'))">
    <main class="wrap main"><article class="legal">
        @include('legal.privacy.'.$locale, ['updated' => $updated])
    </article></main>
</x-fama.layout>
