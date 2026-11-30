<?php

use App\Mail\GoogleConnectedNotice;
use App\Mail\VerifyTalentEmail;
use App\Models\Brand;
use App\Models\Talent;
use App\Models\User;
use App\Services\AccountCreationService;
use App\Services\ProfileCompletionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Google Sign-In for talents (Socialite mocked — no network). ADR-AS: match
 * by google_id; then link by email only for a Google-managed address (@gmail
 * or an `hd` claim) whose Fama account is verified and has no other Google
 * account — the password is never touched; else create a verified Draft
 * talent. Refusals and failures go back to login with a message — never a 500.
 */

/**
 * Bind a Socialite factory whose google driver returns $user from user(), or
 * throws $error when given.
 */
function fakeGoogle(?SocialiteUser $user, ?Throwable $error = null): void
{
    $provider = Mockery::mock(GoogleProvider::class);
    $error
        ? $provider->shouldReceive('user')->andThrow($error)
        : $provider->shouldReceive('user')->andReturn($user);

    $factory = Mockery::mock(SocialiteFactory::class);
    $factory->shouldReceive('driver')->with('google')->andReturn($provider);

    app()->instance(SocialiteFactory::class, $factory);
}

/**
 * A Socialite Google user with the given id/email/name, email_verified flag
 * and (optional) avatar URL.
 */
function googleUser(string $id, string $email, string $name = 'Nour Hassan', bool $verified = true, ?string $avatar = null, ?string $hd = null): SocialiteUser
{
    return (new SocialiteUser)
        ->setRaw(array_filter(['sub' => $id, 'email' => $email, 'email_verified' => $verified, 'hd' => $hd], fn ($v) => $v !== null))
        ->map(['id' => $id, 'email' => $email, 'name' => $name, 'avatar' => $avatar]);
}

const GOOGLE_AVATAR = 'https://lh3.googleusercontent.com/a/photo-id=s96-c';

/**
 * Fake the media disk and Google's avatar host serving a real PNG.
 */
function fakeGoogleAvatarHost(): void
{
    Storage::fake('public');
    Http::fake(['lh3.googleusercontent.com/*' => Http::response(
        UploadedFile::fake()->image('g.png', 400, 400)->get(), 200, ['Content-Type' => 'image/png'],
    )]);
}

it('redirects to Google from /auth/google', function () {
    $this->get('/auth/google')->assertRedirectContains('accounts.google.com');
});

it('ignores a locale query that is not a supported string, and still goes to Google', function (string $query) {
    $this->get('/auth/google?'.$query)
        ->assertRedirectContains('accounts.google.com')
        ->assertSessionMissing('google.locale');
})->with(['array' => 'locale[]=ar', 'unsupported' => 'locale=xx']);

it('keeps a supported locale for the callback', function () {
    $this->get('/auth/google?locale=ar')->assertSessionHas('google.locale', 'ar');
});

it('creates a new talent, logs them in and sends them to onboarding', function () {
    fakeGoogle(googleUser('g-123', 'Nour@Example.com'));

    $this->get('/auth/google/callback')->assertRedirect(route('talent.onboarding'));

    $talent = Talent::where('email', 'nour@example.com')->firstOrFail();
    expect($talent->google_id)->toBe('g-123')
        ->and($talent->display_name)->toBe('Nour Hassan')
        ->and($talent->password)->toBeNull()
        ->and($talent->email_verified_at)->not->toBeNull()
        ->and($talent->is_published)->toBeFalse();
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('links a verified @gmail.com account, keeps its password, and email + password still works', function () {
    $talent = Talent::factory()->create(['email' => 'mona@gmail.com', 'password' => 'Mona-pass-1']);
    $hash = $talent->password;
    fakeGoogle(googleUser('g-456', 'Mona@Gmail.com'));

    $this->get('/auth/google/callback')
        ->assertRedirect(route(app(ProfileCompletionService::class)->homeRoute($talent->fresh())));

    $talent->refresh();
    expect($talent->google_id)->toBe('g-456')
        ->and($talent->password)->toBe($hash);
    expect(Talent::count())->toBe(1);
    $this->assertAuthenticatedAs($talent, 'talent');

    auth('talent')->logout();
    $this->post('/login', ['email' => 'mona@gmail.com', 'password' => 'Mona-pass-1', 'role' => 'talent'])->assertRedirect();
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('refuses to link an existing account whose email is not verified on Fama, and never touches its password', function () {
    $talent = Talent::factory()->create(['email' => 'sara@gmail.com', 'email_verified_at' => null]);
    $hash = $talent->password;
    fakeGoogle(googleUser('g-789', 'sara@gmail.com'));

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'verify your email'));

    $talent->refresh();
    expect($talent->google_id)->toBeNull()
        ->and($talent->password)->toBe($hash)
        ->and($talent->email_verified_at)->toBeNull();
    $this->assertGuest('talent');
});

it('refuses to link a non-gmail address without a Workspace hd claim', function () {
    $talent = Talent::factory()->create(['email' => 'nadia@studio.com']);
    fakeGoogle(googleUser('g-st', 'nadia@studio.com'));

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'Log in with your email and password'));

    expect($talent->fresh()->google_id)->toBeNull();
    $this->assertGuest('talent');
});

it('links a non-gmail address when Google sends a Workspace hd claim', function () {
    $talent = Talent::factory()->create(['email' => 'nadia@studio.com']);
    fakeGoogle(googleUser('g-hd', 'nadia@studio.com', hd: 'studio.com'));

    $this->get('/auth/google/callback')->assertRedirect();

    expect($talent->fresh()->google_id)->toBe('g-hd');
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('refuses an account already linked to a different Google account', function () {
    $talent = Talent::factory()->create(['email' => 'two@gmail.com', 'google_id' => 'g-first']);
    fakeGoogle(googleUser('g-second', 'two@gmail.com'));

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'different Google account'));

    expect($talent->fresh()->google_id)->toBe('g-first');
    $this->assertGuest('talent');
});

it('creates Google talents verified and sends them no verification email', function () {
    Mail::fake();
    fakeGoogle(googleUser('g-new', 'fresh@gmail.com'));

    $this->get('/auth/google/callback')->assertRedirect(route('talent.onboarding'));

    expect(Talent::where('email', 'fresh@gmail.com')->firstOrFail()->hasVerifiedEmail())->toBeTrue();
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('redirects a signed-in talent, brand or admin away from /auth/google', function (string $guard) {
    $account = match ($guard) {
        'talent' => Talent::factory()->create(),
        'brand' => Brand::factory()->create(),
        'admin' => User::factory()->create(),
    };

    $response = $this->actingAs($account, $guard)->get('/auth/google');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toContain('accounts.google.com');
})->with(['talent', 'brand', 'admin']);

/**
 * Simulate a double callback: while THIS callback creates the talent, a
 * parallel one inserts the same google_id/email first (optionally deleting it
 * again), so our INSERT hits the unique index. Returns the log levels seen.
 *
 * @return array{0: Closure(): ?Talent, 1: ArrayObject<int, string>}
 */
function raceGoogleCreate(bool $trashWinner = false): array
{
    $levels = new ArrayObject;
    Event::listen(MessageLogged::class, function (MessageLogged $e) use ($levels) {
        $levels[] = $e->level;
    });

    $winner = null;
    Talent::creating(function () use (&$winner, $trashWinner) {
        if ($winner !== null) {
            return;
        }
        $winner = false; // guard the nested create below
        $winner = Talent::factory()->create(['email' => 'race@gmail.com', 'google_id' => 'g-race']);
        if ($trashWinner) {
            $winner->delete();
        }
    });

    return [function () use (&$winner) {
        return $winner ?: null;
    }, $levels];
}

it('signs in to the winner of a double callback, with no ERROR logged', function () {
    [$winner, $levels] = raceGoogleCreate();
    fakeGoogle(googleUser('g-race', 'race@gmail.com'));

    $this->get('/auth/google/callback')->assertRedirect()->assertSessionMissing('google_error');

    $this->assertAuthenticatedAs($winner(), 'talent');
    expect(Talent::withTrashed()->count())->toBe(1)
        ->and($levels->getArrayCopy())->not->toContain('error')
        ->and($levels->getArrayCopy())->toContain('info'); // the race really happened and was settled
});

it('refuses a double callback whose winner was deleted', function () {
    [, $levels] = raceGoogleCreate(trashWinner: true);
    fakeGoogle(googleUser('g-race', 'race@gmail.com'));

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'can’t be signed in to'));

    $this->assertGuest('talent');
    expect($levels->getArrayCopy())->not->toContain('error');
});

it('rotates the remember token and emails the owner the first time Google is linked to a password account', function () {
    Mail::fake();
    $talent = Talent::factory()->create(['email' => 'mona@gmail.com', 'password' => 'Mona-pass-1', 'remember_token' => 'old-token']);
    $hash = $talent->password;
    fakeGoogle(googleUser('g-456', 'mona@gmail.com'));

    $this->get('/auth/google/callback')->assertRedirect();

    $talent->refresh();
    expect($talent->getRememberToken())->not->toBe('old-token')
        ->and($talent->password)->toBe($hash)
        ->and($talent->google_id)->toBe('g-456');
    Mail::assertQueued(GoogleConnectedNotice::class, fn (GoogleConnectedNotice $mail) => $mail->hasTo('mona@gmail.com')
        && str_contains($mail->resetUrl, '/forgot-password'));

    // A later Google sign-in is not a new connection: no second notice.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->get('/auth/google/callback')->assertRedirect();
    Mail::assertQueued(GoogleConnectedNotice::class, 1);
});

it('sends the Google-connected notice in the language of the login page', function () {
    Mail::fake();
    Talent::factory()->create(['email' => 'mona@gmail.com', 'password' => 'Mona-pass-1']);
    fakeGoogle(googleUser('g-456', 'mona@gmail.com'));

    $this->get('/auth/google?locale=ar');
    $this->get('/auth/google/callback')->assertRedirect();

    Mail::assertQueued(GoogleConnectedNotice::class, fn (GoogleConnectedNotice $mail) => $mail->locale === 'ar'
        && str_contains($mail->resetUrl, '/ar/forgot-password'));
});

it('keeps the Arabic page language through Google sign-in', function () {
    // Success: a new talent lands on the Arabic onboarding.
    fakeGoogle(googleUser('g-ar', 'salma@example.com'));
    expect($this->withSession(['google.locale' => 'ar'])->get('/auth/google/callback')->headers->get('Location'))
        ->toContain('/ar/talent/welcome');
    $this->assertAuthenticated('talent');

    // Failure: back to the Arabic login, with the message in Arabic.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->withSession(['google.locale' => 'ar'])->get('/auth/google/callback?error=access_denied')
        ->assertSessionHas('google_error', 'أُلغي تسجيل الدخول باستخدام Google. يمكنك المحاولة مرة أخرى أو تسجيل الدخول ببريدك الإلكتروني.')
        ->assertRedirectContains('/ar/login');

    // An unsupported value falls back to the default language.
    $this->flushSession();
    expect($this->withSession(['google.locale' => 'xx'])->get('/auth/google/callback?error=access_denied')->headers->get('Location'))
        ->not->toContain('/xx/')->toEndWith('/login');
});

it('logs a Google-connected notice that finally failed to the auth channel', function () {
    $levels = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$levels) {
        $levels[] = [$e->level, $e->message];
    });

    (new GoogleConnectedNotice('Mona', 'https://example.test/forgot-password'))->to('mona@gmail.com')->failed(new RuntimeException('smtp down'));

    expect(collect($levels)->contains(fn ($l) => $l[0] === 'error' && str_contains($l[1], 'Google-connected notice failed')))->toBeTrue();
});

it('links a verified @googlemail.com account like @gmail.com', function () {
    $talent = Talent::factory()->create(['email' => 'omar@googlemail.com']);
    fakeGoogle(googleUser('g-gm', 'omar@googlemail.com'));

    $this->get('/auth/google/callback')->assertRedirect()->assertSessionMissing('google_error');

    expect($talent->fresh()->google_id)->toBe('g-gm');
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('stops an attacker who registered a victim\'s gmail address from getting Google linked', function () {
    Mail::fake();

    // The attacker registers victim@gmail.com with a password they chose.
    $this->post('/register', [
        'account_type' => 'talent', 'name' => 'Not Victim', 'email' => 'victim@gmail.com',
        'password' => 'attacker-pass', 'password_confirmation' => 'attacker-pass',
    ])->assertRedirect();
    $talent = Talent::where('email', 'victim@gmail.com')->firstOrFail();

    $url = null;
    Mail::assertQueued(VerifyTalentEmail::class, function (VerifyTalentEmail $mail) use (&$url) {
        $url = $mail->url;

        return true;
    });

    // The victim (a different browser) opens the email: without the
    // attacker's password they can't log in, so nothing is verified.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->get($url)->assertRedirect(route('login'));
    expect($talent->fresh()->hasVerifiedEmail())->toBeFalse();

    // The victim then uses Google: refused, the account stays unlinked.
    fakeGoogle(googleUser('g-victim', 'victim@gmail.com'));
    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'verify your email'));

    expect($talent->fresh()->google_id)->toBeNull();
    $this->assertGuest('talent');
});

it('returns to login (not a 500) when resolving the talent fails unexpectedly', function () {
    fakeGoogle(googleUser('g-boom', 'boom@gmail.com'));
    $accounts = Mockery::mock(AccountCreationService::class);
    $accounts->shouldReceive('resolveGoogleTalent')->andThrow(new RuntimeException('db down'));
    app()->instance(AccountCreationService::class, $accounts);

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error');
    $this->assertGuest('talent');
});

it('finds a returning talent by google_id even after their email changed', function () {
    $talent = Talent::factory()->create(['email' => 'old@example.com', 'google_id' => 'g-1']);
    fakeGoogle(googleUser('g-1', 'new@example.com'));

    $this->get('/auth/google/callback')->assertRedirect();

    $this->assertAuthenticatedAs($talent, 'talent');
    expect(Talent::count())->toBe(1);
});

it('refuses a Google account whose email is not verified', function () {
    $talent = Talent::factory()->create(['email' => 'eve@example.com']);
    fakeGoogle(googleUser('g-999', 'eve@example.com', verified: false));

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error');

    expect($talent->fresh()->google_id)->toBeNull();
    $this->assertGuest('talent');
});

it('sends a cancelled Google consent back to login with an error', function () {
    $this->get('/auth/google/callback?error=access_denied')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error');

    $this->assertGuest('talent');
});

it('sends an invalid state back to login with an error, not a 500', function () {
    fakeGoogle(null, new InvalidStateException);

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error');

    $this->assertGuest('talent');
});

it('refuses a deleted account instead of creating a duplicate', function () {
    $talent = Talent::factory()->create(['email' => 'gone@example.com']);
    $talent->delete();
    fakeGoogle(googleUser('g-gone', 'gone@example.com'));

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHas('google_error');

    expect(Talent::withTrashed()->count())->toBe(1);
    $this->assertGuest('talent');
});

it('shows the Google button and its error on the login page', function () {
    $this->withSession(['google_error' => 'Google said no.'])
        ->get('/login')
        ->assertOk()
        ->assertSee(route('auth.google.redirect'), false)
        ->assertSee('Google said no.');

    $this->get('/register')->assertOk()->assertSee(route('auth.google.redirect'), false);
});

it('saves the Google picture as the profile photo of a new talent', function () {
    fakeGoogleAvatarHost();
    fakeGoogle(googleUser('g-pic', 'pic@example.com', avatar: GOOGLE_AVATAR));

    $this->get('/auth/google/callback')->assertRedirect(route('talent.onboarding'));

    $media = Talent::where('email', 'pic@example.com')->firstOrFail()->getFirstMedia('avatar');
    expect($media)->not->toBeNull();
    Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
    // The larger size is requested, and the Google URL itself is not kept.
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '=s400-c'));
    expect(json_encode($media->toArray()))->not->toContain('googleusercontent');
});

it('keeps the photo an existing talent already has', function () {
    fakeGoogleAvatarHost();
    $talent = Talent::factory()->create(['email' => 'has@gmail.com']);
    $talent->addMedia(UploadedFile::fake()->image('mine.jpg'))->toMediaCollection('avatar');
    $mine = $talent->getFirstMedia('avatar')->id;
    fakeGoogle(googleUser('g-has', 'has@gmail.com', avatar: GOOGLE_AVATAR));

    $this->get('/auth/google/callback')->assertRedirect();

    expect($talent->fresh()->getFirstMedia('avatar')->id)->toBe($mine);
    Http::assertNothingSent();
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('does not re-sync the photo on later Google sign-ins', function () {
    fakeGoogleAvatarHost();
    $talent = Talent::factory()->create(['email' => 'back@example.com', 'google_id' => 'g-back']);
    fakeGoogle(googleUser('g-back', 'back@example.com', avatar: GOOGLE_AVATAR));

    $this->get('/auth/google/callback')->assertRedirect();

    expect($talent->fresh()->getFirstMedia('avatar'))->toBeNull();
    Http::assertNothingSent();
});

it('still signs the talent in when the avatar download fails', function () {
    Storage::fake('public');
    Http::fake(fn () => throw new ConnectionException('timed out'));
    fakeGoogle(googleUser('g-fail', 'fail@example.com', avatar: GOOGLE_AVATAR));

    $this->get('/auth/google/callback')->assertRedirect(route('talent.onboarding'));

    $talent = Talent::where('email', 'fail@example.com')->firstOrFail();
    expect($talent->getFirstMedia('avatar'))->toBeNull();
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('only downloads avatars from Google over https', function () {
    fakeGoogleAvatarHost();
    fakeGoogle(googleUser('g-evil', 'evil@example.com', avatar: 'https://evil.example.com/a.png'));

    $this->get('/auth/google/callback')->assertRedirect();

    Http::assertNothingSent();
    expect(Talent::where('email', 'evil@example.com')->firstOrFail()->getFirstMedia('avatar'))->toBeNull();
});
