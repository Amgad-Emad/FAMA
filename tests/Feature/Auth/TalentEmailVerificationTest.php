<?php

use App\Actions\Talent\SyncGoLiveState;
use App\Mail\VerifyTalentEmail;
use App\Models\Brand;
use App\Models\Talent;
use App\Services\ProfileCompletionService;
use App\Services\TalentEmailVerificationService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * ADR-AS: talents verify their email. Registration queues a signed link to the
 * TALENT route; an unverified talent can sign in, use the account and do the
 * onboarding but cannot go Live; a Live profile is never pulled down; a
 * password reset proves the inbox.
 */

/** A Private (steps-saved) talent whose email is NOT verified. */
function unverifiedPrivateTalent(): Talent
{
    $talent = Talent::factory()->draft()->goLiveReady()->create(['email_verified_at' => null, 'password' => 'Pass-word-1']);
    app(SyncGoLiveState::class)($talent);

    return $talent->fresh();
}

it('queues the verification email with a signed talent link on registration', function () {
    Mail::fake();

    $this->post('/register', [
        'account_type' => 'talent', 'name' => 'Lina', 'email' => 'lina@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertRedirect(route('talent.onboarding', absolute: false));

    $talent = Talent::where('email', 'lina@example.com')->firstOrFail();
    expect($talent->hasVerifiedEmail())->toBeFalse();

    Mail::assertQueued(VerifyTalentEmail::class, function (VerifyTalentEmail $mail) use ($talent) {
        return $mail->hasTo('lina@example.com')
            && str_contains($mail->url, '/talent/email/verify/'.$talent->id.'/')
            && str_contains($mail->url, 'signature=');
    });
});

it('sends a signed-out click to login, verifies nothing, then verifies after login', function () {
    $talent = unverifiedPrivateTalent();
    $url = app(TalentEmailVerificationService::class)->url($talent);

    // A bare click (mail scanner, or someone with only the inbox) verifies nothing.
    $this->get($url)->assertRedirect(route('login'))->assertSessionHas('status');
    expect($talent->fresh()->hasVerifiedEmail())->toBeFalse();

    // Logging in hands back to the link…
    $this->post('/login', ['email' => $talent->email, 'password' => 'Pass-word-1', 'role' => 'talent'])
        ->assertRedirect($url);
    expect($talent->fresh()->hasVerifiedEmail())->toBeFalse();

    // …which now verifies (the session proves the password owner).
    $this->get($url)->assertRedirect(route(app(ProfileCompletionService::class)->homeRoute($talent->fresh())));
    expect($talent->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('verifies straight away when signed in as that talent', function () {
    $talent = unverifiedPrivateTalent();

    $this->actingAs($talent, 'talent')
        ->get(app(TalentEmailVerificationService::class)->url($talent))
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($talent->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('refuses a link opened while signed in as a different talent', function () {
    $owner = unverifiedPrivateTalent();
    $other = Talent::factory()->create(['email_verified_at' => null]);

    $this->actingAs($other, 'talent')
        ->get(app(TalentEmailVerificationService::class)->url($owner))
        ->assertForbidden()
        ->assertSee('This link is for another account');

    expect($owner->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('keeps the Arabic locale through the verify flow', function () {
    $talent = unverifiedPrivateTalent();
    app()->setLocale('ar');
    $url = app(TalentEmailVerificationService::class)->url($talent);
    app()->setLocale('en');

    expect($url)->toContain('locale=ar');

    // Signed out → the Arabic login page.
    expect($this->get($url)->headers->get('Location'))->toContain('/ar/login');

    // Signed in → the Arabic talent page.
    $this->actingAs($talent, 'talent');
    expect($this->get($url)->headers->get('Location'))->toContain('/ar/talent/');
    expect($talent->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects a tampered, wrong-hash or expired link', function () {
    $talent = unverifiedPrivateTalent();
    $url = app(TalentEmailVerificationService::class)->url($talent);
    $this->actingAs($talent, 'talent');

    $this->get($url.'x')->assertForbidden();

    $wrongHash = URL::temporarySignedRoute('talent.verification.verify', now()->addHour(), ['id' => $talent->id, 'hash' => sha1('someone@else.com')]);
    $this->get($wrongHash)->assertForbidden();

    $this->travel(25)->hours(); // links work for 24 hours
    $this->get($url)->assertForbidden();

    expect($talent->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('lets a talent resend once a minute and five times a day', function () {
    Mail::fake();
    $talent = unverifiedPrivateTalent();
    $this->actingAs($talent, 'talent');

    $this->postJson(route('talent.verification.send'))->assertOk();
    $this->postJson(route('talent.verification.send'))
        ->assertStatus(429)
        ->assertJsonPath('message', 'We just sent you a link. You can ask for another one in a minute.');

    for ($i = 0; $i < 4; $i++) {
        $this->travel(61)->seconds();
        $this->postJson(route('talent.verification.send'))->assertOk();
    }

    $this->travel(61)->seconds();
    $this->postJson(route('talent.verification.send'))
        ->assertStatus(429)
        ->assertJsonPath('message', 'You’ve asked for 5 links today. Use the newest one, or try again tomorrow.');

    Mail::assertQueued(VerifyTalentEmail::class, 5);
});

it('limits sign-ups to five an hour per IP, back on the form with the input kept', function () {
    Mail::fake();

    for ($i = 1; $i <= 5; $i++) {
        $this->post('/register', [
            'account_type' => 'talent', 'name' => "Talent {$i}", 'email' => "t{$i}@example.com",
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('talent.onboarding', absolute: false));
        app('auth')->forgetGuards();
        $this->flushSession();
    }

    $this->from('/register')->post('/register', [
        'account_type' => 'talent', 'name' => 'Talent 6', 'email' => 't6@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])
        ->assertRedirect('/register')
        ->assertSessionHasErrors(['email' => 'Too many new accounts from this connection. Try again in 60 minutes.'])
        ->assertSessionHasInput('email', 't6@example.com');

    expect(Talent::where('email', 't6@example.com')->exists())->toBeFalse();
});

it('does not count failed sign-ups towards the limit', function () {
    Mail::fake();

    // Five attempts that fail validation (the passwords don't match)…
    for ($i = 1; $i <= 5; $i++) {
        $this->from('/register')->post('/register', [
            'account_type' => 'talent', 'name' => 'Lina', 'email' => 'lina@example.com',
            'password' => 'password', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors('password');
    }

    // …do not block the valid one.
    $this->post('/register', [
        'account_type' => 'talent', 'name' => 'Lina', 'email' => 'lina@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertRedirect(route('talent.onboarding', absolute: false));

    expect(Talent::where('email', 'lina@example.com')->exists())->toBeTrue();
});

it('shares one sign-up counter between talent and brand sign-ups', function () {
    Mail::fake();
    config(['features.brands' => true]);

    $signUp = function (string $type, int $i) {
        // Each sign-up is a fresh browser on the same IP.
        app('auth')->forgetGuards();
        $this->flushSession();

        return $this->from('/register')->post('/register', [
            'account_type' => $type, 'name' => "Account {$i}", 'email' => "a{$i}@example.com",
            'password' => 'password', 'password_confirmation' => 'password',
        ]);
    };

    foreach ([1, 2, 3, 4] as $i) {
        $signUp('talent', $i)->assertRedirect(route('talent.onboarding', absolute: false));
    }
    $signUp('brand', 5)->assertRedirect(route('dashboard', absolute: false));

    $signUp('talent', 6)->assertRedirect('/register')
        ->assertSessionHasErrors(['email' => 'Too many new accounts from this connection. Try again in 60 minutes.']);

    expect(Brand::where('email', 'a5@example.com')->exists())->toBeTrue()
        ->and(Talent::where('email', 'a6@example.com')->exists())->toBeFalse();
});

it('lets Google sign-in through after five sign-ups from the same IP', function () {
    Mail::fake();

    for ($i = 1; $i <= 5; $i++) {
        $this->post('/register', [
            'account_type' => 'talent', 'name' => "Talent {$i}", 'email' => "t{$i}@example.com",
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('talent.onboarding', absolute: false));
        app('auth')->forgetGuards();
        $this->flushSession();
    }

    // Google neither checks nor uses the sign-up counter.
    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('user')->andReturn((new SocialiteUser)
        ->setRaw(['sub' => 'g-77', 'email' => 'nour@example.com', 'email_verified' => true])
        ->map(['id' => 'g-77', 'email' => 'nour@example.com', 'name' => 'Nour', 'avatar' => null]));
    $factory = Mockery::mock(SocialiteFactory::class);
    $factory->shouldReceive('driver')->with('google')->andReturn($provider);
    app()->instance(SocialiteFactory::class, $factory);

    $this->get('/auth/google/callback')->assertRedirect(route('talent.onboarding'));

    $this->assertAuthenticated('talent');
    expect(Talent::where('email', 'nour@example.com')->exists())->toBeTrue();
});

it('logs a verification email that finally failed to the auth channel', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
        $logged[] = [$e->level, $e->message];
    });

    (new VerifyTalentEmail('Lina', 'https://example.test/x', 24))->to('lina@example.com')->failed(new RuntimeException('smtp down'));

    expect(collect($logged)->contains(fn ($l) => $l[0] === 'error' && str_contains($l[1], 'Verification email failed')))->toBeTrue();
});

it('lets an unverified talent sign in and do the onboarding, but not go Live', function () {
    $talent = unverifiedPrivateTalent();

    $this->post('/login', ['email' => $talent->email, 'password' => 'Pass-word-1', 'role' => 'talent'])->assertRedirect();
    $this->assertAuthenticatedAs($talent, 'talent');

    $this->get(route('talent.onboarding'))->assertOk()->assertSee('Please verify your email');
    $this->get(route('talent.profile.edit'))->assertOk()->assertSee('Resend email');

    $this->patchJson(route('talent.profile.publish'), ['publish' => true])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Verify your email to go Live. Use the link we emailed you, or send a new one.');
    expect($talent->fresh()->is_published)->toBeFalse();
});

it('lets a verified talent go Live and shows no verify banner', function () {
    $talent = unverifiedPrivateTalent();
    $talent->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($talent->fresh(), 'talent')->get(route('talent.profile.edit'))->assertOk()->assertDontSee('Please verify your email');
    $this->actingAs($talent->fresh(), 'talent')->patchJson(route('talent.profile.publish'), ['publish' => true])
        ->assertOk()->assertJsonPath('data.status', 'live');
});

it('never pulls down a profile that was Live before verification was required', function () {
    $talent = Talent::factory()->goLiveReady()->create(['email_verified_at' => null]);
    expect($talent->fresh()->status->getValue())->toBe('live');

    $this->actingAs($talent->fresh(), 'talent')->patchJson(route('talent.profile.publish'), ['publish' => true])->assertOk();
    app(SyncGoLiveState::class)($talent->fresh());

    expect($talent->fresh()->status->getValue())->toBe('live')
        ->and($talent->fresh()->is_published)->toBeTrue();
});

it('marks the email verified after a successful password reset', function () {
    Notification::fake();
    $talent = Talent::factory()->create(['email_verified_at' => null]);

    $this->post('/forgot-password', ['email' => $talent->email]);

    Notification::assertSentTo($talent, ResetPassword::class, function ($notification) use ($talent) {
        $this->post('/reset-password', [
            'token' => $notification->token, 'email' => $talent->email, 'account' => 'talent',
            'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertSessionHasNoErrors();

        return true;
    });

    expect($talent->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('shows the check-your-inbox page to an unverified talent only', function () {
    $talent = unverifiedPrivateTalent();

    $this->actingAs($talent, 'talent')->get(route('talent.verification.notice'))->assertOk()->assertSee($talent->email);

    $talent->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($talent->fresh(), 'talent')->get(route('talent.verification.notice'))->assertRedirect();
});
