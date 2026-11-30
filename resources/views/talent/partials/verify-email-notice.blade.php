{{--
    "Please verify your email" + Resend (ADR-AS) for an unverified talent. Renders
    nothing once the email is verified. Two looks: the pinned dark bar in the
    talent nav (default) and an inline line on the onboarding Go Live screen
    ($inline = true — that page has no nav). Resend is Ajax via window.fama.post
    (rate-limited server-side; a 429 shows its friendly message).
--}}
@php($verifyTalent = auth('talent')->user())
@if ($verifyTalent && ! $verifyTalent->hasVerifiedEmail())
    @php($inline = $inline ?? false)
    <div @class(['fx-notice fx-verify' => ! $inline, 'ob-verify' => $inline]) role="region" aria-label="{{ __('Email verification') }}"
         x-data="{ busy: false, note: '', async resend() {
             if (this.busy) return;
             this.busy = true;
             try { const r = await window.fama.post('/talent/email/verification-notification'); this.note = r.message; }
             catch (e) { this.note = e.message; }
             finally { this.busy = false; }
         } }">
        <div @class(['fx-wrap fx-in' => ! $inline])>
            @unless ($inline)<svg class="fx-icon" aria-hidden="true"><use href="#fx-i-at"/></svg>@endunless
            <p role="status" aria-live="polite">
                <b>{{ __('Please verify your email') }}</b>
                <span x-text="note || @js(__('We sent a link to :email. You need it to go Live.', ['email' => $verifyTalent->email]))">{{ __('We sent a link to :email. You need it to go Live.', ['email' => $verifyTalent->email]) }}</span>
            </p>
            <button type="button" @class(['fx-ncta' => ! $inline, 'btn btn-2' => $inline]) @click="resend()" :disabled="busy"
                    x-text="busy ? @js(__('Sending…')) : @js(__('Resend email'))">{{ __('Resend email') }}</button>
        </div>
    </div>
@endif
