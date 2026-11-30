<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\GoogleSignInRefused;
use App\Http\Controllers\Controller;
use App\Services\AccountCreationService;
use App\Services\ProfileCompletionService;
use App\Services\TalentProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * "Continue with Google" for TALENTS (the only public sign-in in V1; admins
 * keep /admin/login, brands are off). Thin: Socialite talks to Google,
 * AccountCreationService decides find / link / create, and the landing page
 * is the same one a password login or registration uses.
 */
class GoogleAuthController extends Controller
{
    /**
     * @param  AccountCreationService  $accounts  resolves (links or creates) the talent
     * @param  ProfileCompletionService  $completion  decides an existing talent's landing page
     * @param  TalentProfileService  $profile  copies the Google photo through the avatar pipeline
     */
    public function __construct(
        private readonly AccountCreationService $accounts,
        private readonly ProfileCompletionService $completion,
        private readonly TalentProfileService $profile,
    ) {}

    /**
     * Send the visitor to Google's consent screen, asking only for the basic
     * profile + email scopes (Socialite's defaults: openid, profile, email).
     * The page's language (`?locale=`, from the Google button) is kept for the
     * callback, which runs outside the locale prefix — it decides the language
     * of the "Google was connected" notice. Only a supported locale STRING is
     * kept; anything else (missing, unknown, `?locale[]=…`) stores nothing and
     * the callback falls back to the default language.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        $locale = $request->query('locale');

        if (is_string($locale) && LaravelLocalization::checkLocaleInSupportedLocales($locale)) {
            $request->session()->put('google.locale', $locale);
        } else {
            $request->session()->forget('google.locale');
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle Google's callback. A cancelled consent, an invalid state or any
     * Google error returns to the login page with a message — never a 500.
     * Only an email Google reports as VERIFIED is matched or used to create
     * an account. A new talent goes to onboarding (like a registration); an
     * existing one lands where a password login lands. Refusals (ADR-AS
     * linking rules) and any failure return to login with a message, logged to
     * `auth`. A double-callback race is settled inside the service.
     *
     * The Google photo is copied ONLY when Google was just connected (new
     * account or first link) and the talent has no photo — never on later
     * sign-ins, so a photo the talent removed does not come back. It runs
     * outside the account transaction and never blocks the sign-in.
     *
     * The language chosen on the page (kept by redirect()) is read first, so
     * every way out — the login page on a failure, onboarding or home on
     * success — stays in it (the callback itself has no locale prefix).
     */
    public function callback(Request $request): RedirectResponse
    {
        $locale = $this->chosenLocale((string) $request->session()->pull('google.locale', ''));
        // The callback has no locale prefix: messages (incl. the service's refusals) follow the page's language.
        app()->setLocale($locale);

        if ($request->filled('error')) {
            return $this->fail(__('Google sign-in was cancelled. You can try again or log in with your email.'), $locale);
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::channel('auth')->warning('Google sign-in callback failed: '.$e->getMessage(), ['exception' => $e]);

            return $this->fail(__('We couldn’t sign you in with Google. Please try again.'), $locale);
        }

        $email = $google->getEmail();
        $verified = filter_var($google->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (blank($google->getId()) || blank($email) || ! $verified) {
            return $this->fail(__('Your Google account has no verified email address, so we can’t use it to sign in.'), $locale);
        }

        $googleId = (string) $google->getId();
        $hostedDomain = $google->getRaw()['hd'] ?? null;

        try {
            [$talent, $created, $connected] = $this->accounts->resolveGoogleTalent(
                $googleId, $email, $google->getName(), is_string($hostedDomain) ? $hostedDomain : null,
                $locale,
            );
        } catch (GoogleSignInRefused $e) {
            Log::channel('auth')->info('Google sign-in refused: '.$e->getMessage(), ['google_id' => $googleId]);

            return $this->fail($e->getMessage(), $locale);
        } catch (Throwable $e) {
            Log::channel('auth')->error('Google sign-in failed: '.$e->getMessage(), ['exception' => $e]);

            return $this->fail(__('We couldn’t sign you in with Google. Please try again.'), $locale);
        }

        if ($connected) {
            $this->profile->importGoogleAvatar($talent, $google->getAvatar());
        }

        Auth::guard('talent')->login($talent, remember: true);
        $request->session()->regenerate();
        // Same rules as the password login: never honour a cross-guard
        // intended URL, and the pending feed action was already replayed by
        // the Login event.
        $request->session()->forget(['url.intended', 'feed.return_to']);

        $landing = route($created ? 'talent.onboarding' : $this->completion->homeRoute($talent), absolute: false);

        return redirect()->to(LaravelLocalization::localizeUrl($landing, $locale));
    }

    /**
     * The page language kept for the callback, if it is a supported locale;
     * otherwise the default one.
     */
    private function chosenLocale(string $locale): string
    {
        return LaravelLocalization::checkLocaleInSupportedLocales($locale)
            ? $locale
            : LaravelLocalization::getDefaultLocale();
    }

    /**
     * Back to the login page, in the chosen language, with a one-line Google
     * error (shown by the Google button partial).
     */
    private function fail(string $message, string $locale): RedirectResponse
    {
        return redirect()->to(LaravelLocalization::localizeUrl(route('login', absolute: false), $locale))
            ->with('google_error', $message);
    }
}
