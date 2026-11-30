{{--
    Sent by GoogleConnectedNotice the first time Google is linked to an existing
    talent account that has a password (ADR-AS). The button opens Forgot password.
--}}
@php
    use App\Mail\EmailTheme as T;
@endphp
<x-email.layout
    :title="__('Google sign-in was connected')"
    :eyebrow="__('Account security')"
    :preheader="__('Google sign-in was connected to your Fama account.')"
    :footnote="__('You are receiving this because Google sign-in was connected to the Fama account for this address.')">

    <p class="fm-ink" style="margin:0;color:{{ T::color('ink') }};">{{ __('Hi :name,', ['name' => $name]) }}</p>
    <p class="fm-muted" style="margin:12px 0 20px;color:{{ T::color('muted') }};">
        {{ __('Google sign-in was connected to your Fama account. If you didn’t set this account’s password, reset it now.') }}
    </p>

    <x-email.button :href="$resetUrl">{{ __('Reset my password') }}</x-email.button>

    <p class="fm-muted" style="margin:20px 0 0;font-size:14px;color:{{ T::color('muted') }};">
        {{ __('If you set the password yourself and connected Google, you don’t need to do anything.') }}
    </p>
</x-email.layout>
