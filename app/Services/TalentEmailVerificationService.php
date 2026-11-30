<?php

namespace App\Services;

use App\Mail\VerifyTalentEmail;
use App\Models\Talent;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Talent email verification (ADR-AS) — THE home for sending the link,
 * checking it, and marking an inbox as proven. A verified email is required to
 * go Live (TalentProfileService::publish) and before Google can be linked to
 * an existing account (AccountCreationService::resolveGoogleTalent). Profiles
 * that were Live before this rule are never pulled down.
 */
class TalentEmailVerificationService extends Service
{
    /**
     * Queue the "verify your email" mail in the current locale. A talent who is
     * already verified gets nothing.
     */
    public function send(Talent $talent): void
    {
        if ($talent->hasVerifiedEmail() || blank($talent->email)) {
            return;
        }

        $minutes = $this->expiresInMinutes();

        Mail::to($talent->email)->queue(
            (new VerifyTalentEmail((string) ($talent->display_name ?: $talent->email), $this->url($talent), intdiv($minutes, 60) ?: 1))
                ->locale(app()->getLocale())
        );
    }

    /**
     * The signed, expiring talent verification URL (id + sha1 of the email,
     * the same shape as Laravel's own verification link) + the locale the
     * talent was using, so the pages after the link stay in that language.
     * The locale is part of the signature.
     */
    public function url(Talent $talent): string
    {
        return URL::temporarySignedRoute(
            'talent.verification.verify',
            now()->addMinutes($this->expiresInMinutes()),
            ['id' => $talent->getKey(), 'hash' => sha1($talent->getEmailForVerification()), 'locale' => app()->getLocale()],
        );
    }

    /**
     * The supported locale named by a verification link, else the default.
     */
    public function linkLocale(?string $locale): string
    {
        return in_array($locale, LaravelLocalization::getSupportedLanguagesKeys(), true)
            ? $locale
            : LaravelLocalization::getDefaultLocale();
    }

    /**
     * Verify from the signed link. Only ever called for the talent SIGNED IN
     * on this browser (the controller checks) — the link alone proves the
     * inbox, the session proves the password owner. The signature is checked
     * by the route's `signed` middleware; this checks the hash still matches
     * the talent's CURRENT email. Returns false for a mismatch; true when
     * verified (or already was).
     */
    public function verify(Talent $talent, string $hash): bool
    {
        if (! hash_equals(sha1($talent->getEmailForVerification()), $hash)) {
            return false;
        }

        $this->markVerified($talent);

        return true;
    }

    /**
     * Mark the email verified (no-op when it already is). Used by the link and
     * by a successful password reset, which proves the same inbox.
     */
    public function markVerified(Talent $talent): void
    {
        if ($talent->hasVerifiedEmail()) {
            return;
        }

        $talent->markEmailAsVerified();
        event(new Verified($talent));
    }

    /**
     * How long a verification link works (Laravel's auth.verification.expire).
     */
    private function expiresInMinutes(): int
    {
        return (int) config('auth.verification.expire', 60);
    }
}
