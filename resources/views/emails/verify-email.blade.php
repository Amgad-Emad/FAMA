{{--
    Sent by VerifyTalentEmail when a talent registers (or asks for a new link).
    The button is the signed talent verification URL (ADR-AS).
--}}
@php
    use App\Mail\EmailTheme as T;
@endphp
<x-email.layout
    :title="__('Verify your email')"
    :eyebrow="__('One step to go')"
    :preheader="__('Confirm this is your email address so you can go Live on Fama.')"
    :footnote="__('You are receiving this because this address was used to create a Fama account. If that wasn’t you, ignore this email.')">

    <p class="fm-ink" style="margin:0;color:{{ T::color('ink') }};">{{ __('Hi :name,', ['name' => $name]) }}</p>
    <p class="fm-muted" style="margin:12px 0 20px;color:{{ T::color('muted') }};">
        {{ __('Confirm this is your email address. You need a verified email to go Live, and to connect Google to your account.') }}
    </p>

    <x-email.button :href="$url">{{ __('Verify my email') }}</x-email.button>

    <p class="fm-muted" style="margin:20px 0 0;font-size:14px;color:{{ T::color('muted') }};">
        {{ __('This link works for :hours hours. We’ll ask you to log in to Fama first if you aren’t already. If it has expired, log in and send a new one.', ['hours' => $hours]) }}
    </p>
</x-email.layout>
