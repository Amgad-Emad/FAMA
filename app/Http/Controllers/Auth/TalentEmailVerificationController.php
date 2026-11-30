<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Talent;
use App\Services\ProfileCompletionService;
use App\Services\TalentEmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Talent email verification (ADR-AS) on the TALENT guard — Breeze's own
 * verification routes sit behind the admin-only `auth`, so talents get these.
 * The logic lives in TalentEmailVerificationService.
 */
class TalentEmailVerificationController extends Controller
{
    /**
     * @param  TalentEmailVerificationService  $verification  sends and checks links
     * @param  ProfileCompletionService  $completion  decides the talent's landing page
     */
    public function __construct(
        private readonly TalentEmailVerificationService $verification,
        private readonly ProfileCompletionService $completion,
    ) {}

    /**
     * The "check your inbox" page (a verified talent goes straight on).
     */
    public function notice(): View|RedirectResponse
    {
        $talent = $this->talent();

        return $talent->hasVerifiedEmail()
            ? redirect()->route($this->completion->homeRoute($talent))
            : view('talent.verify-email', ['email' => $talent->email]);
    }

    /**
     * The link from the email. The route's `signed` middleware has checked the
     * signature and expiry. The link proves the inbox; the SESSION proves the
     * password owner, so it only verifies when this browser is signed in as
     * THAT talent (ADR-AS):
     *  - signed out → the login page (in the link's language); after a
     *    successful login AuthenticatedSessionController hands back to this
     *    link (url.intended), which then verifies. A bare click — a mail
     *    scanner, or someone holding only the inbox — verifies nothing;
     *  - signed in as a different talent → refused, nothing verified;
     *  - signed in as that talent → verified (hash = their CURRENT email).
     */
    public function verify(Request $request, int $id, string $hash): RedirectResponse|Response
    {
        $locale = $this->verification->linkLocale($request->query('locale'));
        $current = auth('talent')->user();

        if (! $current instanceof Talent) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->to(LaravelLocalization::localizeUrl(route('login', absolute: false), $locale))
                ->with('status', __('Log in to verify your email.', [], $locale));
        }

        if ((int) $current->getKey() !== $id) {
            app()->setLocale($locale);

            return response()->view('talent.verify-email', ['email' => $current->email, 'mismatch' => true], 403);
        }

        if (! $this->verification->verify($current, $hash)) {
            abort(403, __('This verification link is not valid.', [], $locale));
        }

        return redirect()->to(LaravelLocalization::localizeUrl(route($this->completion->homeRoute($current->fresh()), absolute: false), $locale))
            ->with('status', __('Your email is verified.', [], $locale));
    }

    /**
     * Send a new link (Ajax, rate-limited by the route).
     */
    public function resend(): JsonResponse
    {
        $talent = $this->talent();

        if ($talent->hasVerifiedEmail()) {
            return response()->success(['verified' => true], __('Your email is already verified.'));
        }

        $this->verification->send($talent);

        return response()->success(['verified' => false], __('We sent a new link to :email.', ['email' => $talent->email]));
    }

    /**
     * The signed-in talent (the route group's auth:talent guarantees one).
     */
    private function talent(): Talent
    {
        return auth('talent')->user();
    }
}
