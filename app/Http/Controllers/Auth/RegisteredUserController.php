<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Talent;
use App\Services\AccountCreationService;
use App\Support\Features;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Public self-registration. The applicant chooses an account type — talent or
 * brand ONLY (admin self-signup is forbidden, ADR-I). The chosen type decides
 * which entity is created (via AccountCreationService), which table the email
 * must be unique in, and which guard the new account is logged into.
 */
class RegisteredUserController extends Controller
{
    public function __construct(private readonly AccountCreationService $accounts) {}

    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request for the chosen account type.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // 5 sign-ups an hour per IP — only SUCCESSFUL ones count (hit after the
        // account exists), so typos and taken emails never lock anyone out.
        // check → create → hit runs under a per-IP lock, so parallel requests
        // can't all pass the check before any of them is counted.
        $limit = RateLimiter::limiter('register')($request);

        try {
            [$account, $guard] = Cache::lock('register:'.$request->ip(), 10)
                ->block(5, fn () => $this->createAccount($request, $limit));
        } catch (LockTimeoutException) {
            throw $this->limitReached($limit);
        }

        Auth::guard($guard)->login($account);
        $request->session()->regenerate();
        // Never honour a cross-guard intended URL (same rule as login).
        $request->session()->forget('url.intended');

        // A new talent starts the guided onboarding (ADR-AR) — five screens to a complete portfolio.
        return $guard === 'talent' ? redirect()->route('talent.onboarding') : redirect()->route('dashboard');
    }

    /**
     * Check the limit, validate, create the account for the chosen type and
     * count it. Runs under the per-IP lock (see store()).
     *
     * @return array{0: Talent|Brand, 1: string} the account and its guard
     *
     * @throws ValidationException
     */
    private function createAccount(Request $request, Limit $limit): array
    {
        $this->ensureCanRegister($limit);

        // Brand self-registration is gated behind the `brands` feature flag: V1
        // ships talent-only, so only 'talent' is accepted when brands are off.
        $allowBrand = Features::brands();

        $type = $allowBrand ? $request->input('account_type') : 'talent';
        // Email uniqueness is scoped to the chosen entity's own table.
        $emailTable = $type === 'brand' ? 'brands' : 'talents';

        $data = $request->validate([
            'account_type' => ['required', Rule::in($allowBrand ? ['talent', 'brand'] : ['talent'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique($emailTable, 'email')],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], $this->messages());

        [$account, $guard] = $data['account_type'] === 'brand'
            ? [$this->accounts->createBrand($data), 'brand']
            : [$this->accounts->createTalent($data), 'talent'];

        RateLimiter::hit($this->limiterKey($limit), $limit->decaySeconds);

        return [$account, $guard];
    }

    /**
     * Refuse a sign-up once this IP has made 5 accounts in the hour: back to
     * the form (input kept) with a field error, not the 429 page.
     *
     * @throws ValidationException
     */
    private function ensureCanRegister(Limit $limit): void
    {
        if (RateLimiter::tooManyAttempts($this->limiterKey($limit), $limit->maxAttempts)) {
            throw $this->limitReached($limit);
        }
    }

    /**
     * The limit error on the form (input kept): used when the limit is reached
     * and when the per-IP lock can't be had in time — never a 500.
     */
    private function limitReached(Limit $limit): ValidationException
    {
        $key = $this->limiterKey($limit);

        return ValidationException::withMessages([
            'email' => __('Too many new accounts from this connection. Try again in :minutes minutes.', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
            ]),
        ]);
    }

    /**
     * The cache key for the named `register` limiter (AppServiceProvider) —
     * prefixed like the throttle middleware does, so names never collide.
     */
    private function limiterKey(Limit $limit): string
    {
        return md5('register'.$limit->key);
    }

    /**
     * Friendly field messages (the fama-ui register copy) — notably the taken
     * email, which points the person at logging in instead of a bare "has already
     * been taken".
     *
     * @return array<string, string>
     */
    private function messages(): array
    {
        $password = __('Use at least 8 characters, and mix in letters, numbers or symbols.');
        $email = __('Enter an email address like name@studio.com.');

        return [
            'name.required' => __('Add your full name.'),
            'email.required' => $email,
            'email.email' => $email,
            'email.unique' => __('This email already has an account. Log in instead.'),
            'password.required' => $password,
            'password.min' => $password,
            'password.confirmed' => __("The passwords don't match."),
        ];
    }
}
