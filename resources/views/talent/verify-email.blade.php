{{-- "Check your inbox" (talent.verification.notice, ADR-AS). The nav carries the
     resend bar; this page just says what to do. With $mismatch it is the 403
     answer to a verification link opened while signed in as ANOTHER talent. --}}
<x-fama.layout :title="__('Verify your email')" mode="talent">
    <main class="wrap main"><div style="max-width:620px">
        @if ($mismatch ?? false)
            <h1 class="h1">{{ __('This link is for another account') }}</h1>
            <p class="meta" style="margin-top:var(--s3);font-size:16px">{{ __('You’re logged in as :email, but this verification link belongs to a different Fama account. Log out, open the link again, and log in with the account it was sent to.', ['email' => $email]) }}</p>
        @else
            <h1 class="h1">{{ __('Verify your email') }}</h1>
            <p class="meta" style="margin-top:var(--s3);font-size:16px">{{ __('We sent a link to :email. Open it while you’re logged in to Fama (we’ll ask you to log in if you aren’t) — you need a verified email to go Live. You can keep building your profile meanwhile.', ['email' => $email]) }}</p>
        @endif
        <p style="margin-top:var(--s5)"><a class="btn" href="{{ route('talent.profile.edit') }}">{{ __('Back to your profile') }}</a></p>
    </div></main>
</x-fama.layout>
