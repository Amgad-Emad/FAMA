<?php

use App\Models\Brand;
use App\Models\Talent;
use App\Models\User;
use App\Services\TalentProfileService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Edit profile → Password (PUT /talent/profile/password). A Google-only
 * talent SETS a password without a current one and can then log in with
 * email + password; a talent with a password must give the current one.
 * Neither path touches google_id.
 */
it('lets a Google-only talent set a password without a current one, then log in with it', function () {
    $talent = Talent::factory()->create(['email' => 'g@example.com', 'password' => null, 'google_id' => 'g-1']);

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertOk()
        ->assertJsonPath('data.has_password', true);

    $talent->refresh();
    expect(Hash::check('New-pass-123', $talent->password))->toBeTrue()
        ->and($talent->google_id)->toBe('g-1'); // Google stays linked

    auth('talent')->logout();
    $this->post('/login', ['email' => 'g@example.com', 'password' => 'New-pass-123', 'role' => 'talent'])
        ->assertRedirect();
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('applies the registration rules to a new password', function () {
    $talent = Talent::factory()->create(['password' => null]);

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['password' => 'short', 'password_confirmation' => 'different'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

it('requires the current password to change an existing one', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123', 'google_id' => 'g-2']);

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['current_password' => 'wrong', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['current_password' => 'Old-pass-123', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertOk();

    $talent->refresh();
    expect(Hash::check('New-pass-123', $talent->password))->toBeTrue()
        ->and($talent->google_id)->toBe('g-2');
});

it('shows Set password without a current-password field to a Google-only talent', function () {
    $talent = Talent::factory()->create(['password' => null]);

    $this->actingAs($talent, 'talent')->get(route('talent.profile.edit'))
        ->assertOk()
        ->assertSee('Set password')
        ->assertSee('talentPassword({ hasPassword: false })', false);
});

/**
 * The talent guard's remember cookie value (id|token|password hash) as the
 * SessionGuard writes it.
 */
function talentRecaller(Talent $talent): array
{
    $guard = auth()->guard('talent');

    return [$guard->getRecallerName(), $talent->id.'|'.$talent->getRememberToken().'|'.$guard->hashPasswordForCookie($talent->getAuthPassword())];
}

it('prohibits current_password for a Google-only talent', function () {
    $talent = Talent::factory()->create(['password' => null]);

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['current_password' => 'x', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');
});

it('rate-limits the password endpoint to 6 a minute', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123']);

    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($talent, 'talent')
            ->putJson('/talent/profile/password', ['current_password' => 'wrong', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
            ->assertUnprocessable();
    }

    $this->actingAs($talent, 'talent')
        ->putJson('/talent/profile/password', ['current_password' => 'wrong', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertStatus(429);
});

it('sends only has_password to Edit profile, never the hash', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123']);

    $this->actingAs($talent, 'talent')->get(route('talent.profile.edit'))
        ->assertOk()
        ->assertSee('talentPassword({ hasPassword: true })', false)
        ->assertDontSee($talent->password, false);
});

it('rotates the remember token on a password change so old remember cookies stop working', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123', 'remember_token' => 'old-token']);
    [$name, $oldCookie] = talentRecaller($talent);

    // The old cookie works before the change...
    $this->withCookie($name, $oldCookie)->get(route('talent.profile.edit'))->assertOk();
    $this->assertAuthenticatedAs($talent, 'talent');

    // (Fresh guards + session between "devices" — logout() would rotate the
    // token itself and hide what this test checks.)
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($talent->fresh(), 'talent')
        ->putJson('/talent/profile/password', ['current_password' => 'Old-pass-123', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertOk();
    expect($talent->fresh()->getRememberToken())->not->toBe('old-token');

    // ...and not after it.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->withCookie($name, $oldCookie)->get(route('talent.profile.edit'))->assertRedirect();
    $this->assertGuest('talent');
});

it('keeps the current session signed in after a password change and ends other sessions', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123']);
    $oldHash = auth()->guard('talent')->hashPasswordForCookie($talent->getAuthPassword());

    $this->actingAs($talent, 'talent')->get(route('talent.profile.edit'))->assertOk();
    $this->putJson('/talent/profile/password', ['current_password' => 'Old-pass-123', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertOk();

    // This session: still in, on talent AND site-wide pages (the middleware re-stored the new hash).
    $this->get(route('talent.profile.edit'))->assertOk();
    $this->getJson('/notifications')->assertOk();
    $this->assertAuthenticatedAs($talent, 'talent');

    // Another session still carrying the OLD hash: signed out.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($talent->fresh(), 'talent')
        ->withSession(['password_hash_talent' => $oldHash])
        ->get(route('talent.profile.edit'))
        ->assertRedirect();
    $this->assertGuest('talent');
});

it('re-issues the remember cookie for the device that changed the password', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123', 'remember_token' => 'old-token']);
    [$name, $oldCookie] = talentRecaller($talent);

    $response = $this->actingAs($talent, 'talent')->withCookie($name, $oldCookie)->withCredentials()
        ->putJson('/talent/profile/password', ['current_password' => 'Old-pass-123', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
        ->assertOk();

    $response->assertCookie($name);
    $fresh = $talent->fresh();
    expect($response->getCookie($name, false)->getValue())->not->toBe($oldCookie);
    expect($fresh->getRememberToken())->not->toBe('old-token');
});

it('ends an old talent session on feed, posts and notifications too, not only /talent/*', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123']);
    $oldHash = auth()->guard('talent')->hashPasswordForCookie($talent->getAuthPassword());
    app(TalentProfileService::class)->updatePassword($talent, 'New-pass-123');

    $oldSession = function () use ($talent, $oldHash) {
        app('auth')->forgetGuards();
        $this->flushSession();

        return $this->actingAs($talent->fresh(), 'talent')->withSession(['password_hash_talent' => $oldHash]);
    };

    $oldSession()->postJson('/posts', ['body' => 'Hello'])->assertUnauthorized();
    $this->assertGuest('talent');

    $oldSession()->getJson('/notifications')->assertUnauthorized();
    $this->assertGuest('talent');

    $oldSession()->get('/feed')->assertRedirect(route('login'));
    $this->assertGuest('talent');
});

it('kicks out a session that logged in but never opened a talent page, after a reset', function () {
    $talent = Talent::factory()->create(['password' => 'Old-pass-123']);

    // Log in, then only ever browse public pages.
    $this->post('/login', ['email' => $talent->email, 'password' => 'Old-pass-123', 'role' => 'talent'])->assertRedirect();
    expect(session('password_hash_talent'))->not->toBeNull(); // stored on Login (finding #3)

    // The password is reset elsewhere.
    app(TalentProfileService::class)->updatePassword($talent->fresh(), 'New-pass-123');

    app('auth')->forgetGuards();
    app('auth')->shouldUse('admin');
    $this->get('/feed')->assertRedirect(route('login'));
    $this->assertGuest('talent');
});

it('keeps other sessions of a Google-only talent who sets a first password', function () {
    $talent = Talent::factory()->create(['password' => null, 'google_id' => 'g-1']);

    // A Google session has no password hash to compare.
    $this->actingAs($talent, 'talent')->get('/feed')->assertOk();
    expect(session('password_hash_talent'))->toBeNull();

    // A first password is set on another device.
    app(TalentProfileService::class)->updatePassword($talent->fresh(), 'New-pass-123');

    // This (Google-proven) session stays signed in.
    app('auth')->forgetGuards();
    $this->actingAs($talent->fresh(), 'talent')->getJson('/notifications')->assertOk();
    $this->assertAuthenticatedAs($talent, 'talent');
});

it('leaves admin and brand sessions alone', function (string $guard) {
    if ($guard === 'admin') {
        (new RolesAndPermissionsSeeder)->run();
        $account = User::factory()->create();
        $account->assignRole('super-admin');
        $page = route('admin.dashboard');
    } else {
        $account = Brand::factory()->create();
        $page = route('brand.dashboard');
    }

    // Stale hashes would sign them out IF the check ran on their guard.
    $this->actingAs($account, $guard)
        ->withSession(['password_hash_talent' => 'stale', "password_hash_{$guard}" => 'stale'])
        ->get($page)
        ->assertSuccessful();
    $this->assertAuthenticatedAs($account, $guard);
})->with(['admin', 'brand']);

it('does not sign out a talent who logs in over another talent\'s session', function () {
    $first = Talent::factory()->create(['password' => 'First-pass-1']);
    $second = Talent::factory()->create(['password' => 'Second-pass-1']);

    // forgetGuards() (+ the default admin guard) between calls = a fresh request, as in a browser.
    $this->post('/login', ['email' => $first->email, 'password' => 'First-pass-1', 'role' => 'talent']);
    app('auth')->forgetGuards();
    $this->get(route('talent.profile.edit'))->assertOk();
    app('auth')->forgetGuards();
    app('auth')->shouldUse('admin'); // auth:talent switched the default guard in this test app

    $this->post('/login', ['email' => $second->email, 'password' => 'Second-pass-1', 'role' => 'talent']);
    app('auth')->forgetGuards();
    $this->get(route('talent.profile.edit'))->assertOk();
    $this->assertAuthenticatedAs($second, 'talent');
});
