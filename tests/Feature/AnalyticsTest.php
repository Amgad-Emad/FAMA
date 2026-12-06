<?php

use App\Models\Project;
use App\Models\Talent;
use App\Models\TalentType;
use App\Models\User;
use App\Services\ProjectCreditService;
use App\Services\TalentEmailVerificationService;
use Database\Seeders\BlockTypeSeeder;
use Database\Seeders\SpecialitySeeder;
use Database\Seeders\TalentTypeSeeder;
use Illuminate\Support\Facades\URL;

/**
 * Google Analytics 4 (App\Support\Analytics): the script and the cookie
 * banner appear only in production with a Measurement ID, and only on PUBLIC
 * pages (the indexable-route allowlist) — never on auth pages, the talent
 * area, notifications, admin pages, for signed-in staff, in ?preview /
 * ?visitor variants or embedded previews; Consent Mode v2 defaults every
 * storage type to denied, gtag.js is never in the page itself (consent.js
 * loads it only after "Accept"), page_location never carries the query and
 * page_referrer is cut to an origin. A page that asked for noindex (not-live
 * or private profile, draft or link-only project) never carries GA either;
 * the reset / verify pages send Referrer-Policy: no-referrer.
 */
const GA_TEST_ID = 'G-TEST000000';

/**
 * Pretend to be production with a Measurement ID set.
 */
function asProductionWithGa(?string $id = GA_TEST_ID): void
{
    config(['services.google_analytics.id' => $id]);
    app()->detectEnvironment(fn () => 'production');
}

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('loads analytics and the banner in production when an ID is set', function () {
    asProductionWithGa();

    $html = $this->get(route('feed'))->assertOk()->getContent();

    expect($html)
        ->toContain('window.famaAnalytics = { id: \''.GA_TEST_ID.'\' }')
        ->toContain('fama-ui/js/consent.js')
        ->toContain('id="fama-consent"')
        ->toContain('data-consent="granted"')
        ->toContain('data-consent="denied"')
        ->toContain('data-consent-open');   // footer "Cookie settings"
});

it('defaults every consent type to denied, before gtag.js could ever load', function () {
    asProductionWithGa();

    $html = $this->get(route('privacy'))->assertOk()->getContent();
    preg_match("/gtag\('consent', 'default', \{(.*?)\}\);/s", $html, $m);

    expect($m)->not->toBeEmpty();
    foreach (['analytics_storage', 'ad_storage', 'ad_user_data', 'ad_personalization'] as $type) {
        expect($m[1])->toContain("{$type}: 'denied'");
    }
    // gtag.js is not in the page: consent.js injects it only after "Accept".
    expect($html)->not->toContain('googletagmanager.com')
        ->and(file_get_contents(public_path('fama-ui/js/consent.js')))
        ->toContain("if (choice === 'granted') { start(); }")
        ->toContain('googletagmanager.com/gtag/js');
});

it('sends no personal data to Google Analytics', function () {
    asProductionWithGa();
    $talent = Talent::factory()->create(['display_name' => 'Lina Haddad', 'email' => 'lina@example.test']);

    $html = $this->actingAs($talent, 'talent')->get(route('feed'))->assertOk()->getContent();
    preg_match('/<script>\s*window\.dataLayer.*?<\/script>/s', $html, $m);

    expect($m[0])->not->toContain('lina@example.test')->not->toContain('Lina Haddad')
        ->not->toContain('user_id')->not->toContain((string) $talent->id);
});

it('never loads outside production, or without an ID', function () {
    config(['services.google_analytics.id' => GA_TEST_ID]);   // testing env
    $this->get(route('feed'))->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false);

    asProductionWithGa(null);
    $this->get(route('feed'))->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('data-consent-open', false);

    asProductionWithGa('');
    $this->get(route('feed'))->assertOk()->assertDontSee('famaAnalytics');
});

it('never loads on admin pages or for signed-in staff', function () {
    asProductionWithGa();

    $this->get(route('admin.login'))->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false);

    $admin = User::factory()->create();
    $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk()->assertDontSee('famaAnalytics');
    // staff browsing the public site is internal traffic
    $this->actingAs($admin, 'admin')->get(route('feed'))->assertOk()->assertDontSee('famaAnalytics');
});

it('loads on a public profile, with the banner first in the body', function () {
    asProductionWithGa();
    $talent = Talent::factory()->create(['is_published' => true]);

    $html = $this->get(route('talent.public', ['slug' => $talent->slug]))->assertOk()->getContent();

    expect($html)->toContain('famaAnalytics')
        ->and(preg_match('/<body[^>]*>\s*(?:<!--.*?-->\s*)?<section class="fx-consent"/s', $html))->toBe(1);
});

it('never loads on auth pages', function () {
    asProductionWithGa();

    foreach ([route('login'), route('register'), route('password.request'), route('password.reset', ['token' => 'abc'])] as $url) {
        $this->get($url)->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false);
    }
});

it('never loads in the talent area or on notifications', function () {
    asProductionWithGa();
    $talent = Talent::factory()->create(['is_published' => true]);

    $this->actingAs($talent, 'talent')->get(route('talent.profile.edit'))->assertOk()->assertDontSee('famaAnalytics');
    $this->actingAs($talent, 'talent')->get(route('notifications.page'))->assertOk()->assertDontSee('famaAnalytics');
});

it('never loads on the ?preview or ?visitor variant of a public page', function () {
    asProductionWithGa();
    $talent = Talent::factory()->create(['is_published' => true]);
    $url = route('talent.public', ['slug' => $talent->slug]);

    $this->get($url.'?preview=1')->assertOk()->assertDontSee('famaAnalytics');
    $this->get($url.'?visitor=1')->assertOk()->assertDontSee('famaAnalytics');
});

it('sends page_location without the query string', function () {
    $js = file_get_contents(public_path('fama-ui/js/consent.js'));

    expect($js)->toContain('page_location: window.location.origin + window.location.pathname')
        ->not->toContain('location.href')
        ->not->toContain('location.search');
});

it('never counts the onboarding preview iframe of your own profile', function () {
    asProductionWithGa();
    $talent = Talent::factory()->create(['is_published' => true]);

    $this->actingAs($talent, 'talent')->get(route('talent.public', ['slug' => $talent->slug]).'?embed=1')
        ->assertOk()->assertDontSee('famaAnalytics');
});

it('sends page_referrer as an origin only — never a path or query', function () {
    $js = file_get_contents(public_path('fama-ui/js/consent.js'));

    expect($js)
        ->toContain('config.page_referrer = referrer')
        ->toContain('var url = new URL(document.referrer);')
        ->toContain('origin === window.location.origin ? window.location.origin : origin')
        ->toContain('if (!document.referrer) { return null; }')
        // non-special schemes (android-app://com.google.android.gm/ → origin "null") give protocol + // + host,
        // and anything unreducible is an explicit placeholder, so gtag never falls back to document.referrer
        ->toContain("if (!origin || origin === 'null') {")
        ->toContain("return url.host ? url.protocol + '//' + url.host : NO_REFERRER;")
        ->toContain("var NO_REFERRER = '(not set)';")
        ->toContain("} catch (e) {\n            return NO_REFERRER;")
        // set BEFORE config, so every later hit (Enhanced Measurement after replaceState) reuses the cleaned values
        ->toMatch("/window\\.gtag\\('set', page\\);[\\s\\S]*window\\.gtag\\('config', cfg\\.id, config\\);/")
        ->toContain('var page = { page_location: window.location.origin + window.location.pathname };')
        ->toContain('if (referrer) { page.page_referrer = referrer; }')
        // the raw referrer is never handed to gtag
        ->not->toMatch('/page_referrer:\s*document\.referrer/')
        ->not->toContain('URL(document.referrer).pathname')
        ->not->toContain('URL(document.referrer).search')
        ->not->toContain('url.pathname')
        ->not->toContain('url.search')
        ->not->toContain('url.href');
});

it('sends Referrer-Policy: no-referrer on the password reset and email verification pages', function () {
    $this->get(route('password.request'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get(route('password.reset', ['token' => 'abc']))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $this->post(route('password.email'), ['email' => 'nobody@example.test'])->assertHeader('Referrer-Policy', 'no-referrer');
    $this->post(route('password.store'), ['token' => 'abc', 'email' => 'nobody@example.test'])->assertHeader('Referrer-Policy', 'no-referrer');

    // default (admin) verification
    $admin = User::factory()->unverified()->create();
    $this->actingAs($admin, 'admin')->get(route('verification.notice'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $signed = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $admin->id, 'hash' => sha1($admin->email)]);
    $this->actingAs($admin, 'admin')->get($signed)->assertHeader('Referrer-Policy', 'no-referrer');
    app('auth')->forgetGuards();

    // talent verification
    $talent = Talent::factory()->create(['email_verified_at' => null]);
    $this->actingAs($talent, 'talent')->get(route('talent.verification.notice'))->assertHeader('Referrer-Policy', 'no-referrer');
    $this->actingAs($talent, 'talent')->get(app(TalentEmailVerificationService::class)->url($talent))->assertHeader('Referrer-Policy', 'no-referrer');
});

it('sends Referrer-Policy: no-referrer even when a verification signature is expired or tampered with', function () {
    // talent link: expired, then tampered
    $talent = Talent::factory()->create(['email_verified_at' => null]);
    $expired = URL::temporarySignedRoute('talent.verification.verify', now()->subMinute(), ['id' => $talent->id, 'hash' => sha1($talent->email)]);
    $this->actingAs($talent, 'talent')->get($expired)->assertForbidden()->assertHeader('Referrer-Policy', 'no-referrer');
    $tampered = app(TalentEmailVerificationService::class)->url($talent).'x';
    $this->actingAs($talent, 'talent')->get($tampered)->assertForbidden()->assertHeader('Referrer-Policy', 'no-referrer');
    app('auth')->forgetGuards();

    // default (admin) link, tampered
    $admin = User::factory()->unverified()->create();
    $signed = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $admin->id, 'hash' => sha1($admin->email)]);
    $this->actingAs($admin, 'admin')->get($signed.'x')->assertForbidden()->assertHeader('Referrer-Policy', 'no-referrer');
});

it('leaves the referrer policy alone on other pages', function () {
    $this->get(route('login'))->assertOk()->assertHeaderMissing('Referrer-Policy');
});

it('never loads on a page that asked for noindex', function () {
    asProductionWithGa();
    $private = Talent::factory()->create(['is_published' => false, 'status' => 'unpublished']);
    $live = Talent::factory()->create(['is_published' => true]);

    // the not-live page a visitor gets for a private profile
    $this->get(route('talent.public', ['slug' => $private->slug]))
        ->assertNotFound()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false)->assertDontSee('data-consent-open', false);

    // the owner looking at their own private profile
    $this->actingAs($private, 'talent')->get(route('talent.public', ['slug' => $private->slug]))
        ->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false)->assertDontSee('data-consent-open', false);
    app('auth')->forgetGuards();
    $this->flushSession();   // another talent signs in next (the stored password hash would sign them out)

    // a draft project (owner only) and a link-only project (anyone with the URL)
    $draft = Project::factory()->for($live)->draft()->create();
    $this->actingAs($live, 'talent')->get(route('talent.work', ['slug' => $live->slug, 'project' => $draft]))
        ->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false)->assertDontSee('data-consent-open', false);
    app('auth')->forgetGuards();

    $link = Project::factory()->for($live)->linkOnly()->create();
    $this->get(route('talent.work', ['slug' => $live->slug, 'project' => $link]))
        ->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false)->assertDontSee('data-consent-open', false);
});

it('never loads on a public project whose home owner is not Live — for the owner or a co-owner', function () {
    $this->seed([TalentTypeSeeder::class, SpecialitySeeder::class, BlockTypeSeeder::class]);   // before "production" (seeding would prompt)
    asProductionWithGa();
    $private = Talent::factory()->create(['is_published' => false, 'status' => 'unpublished']);
    $coOwner = Talent::factory()->create(['is_published' => true]);
    $project = Project::factory()->for($private)->create(['visibility' => Project::PUBLIC]);
    $credit = app(ProjectCreditService::class)->add($project, [
        'talent_id' => $coOwner->id,
        'talent_type_id' => TalentType::where('slug', 'styling')->value('id'),
        'role' => 'Stylist',
    ]);
    app(ProjectCreditService::class)->accept($credit);
    $url = route('talent.work', ['slug' => $private->slug, 'project' => $project]);

    // the home owner
    $this->actingAs($private, 'talent')->get($url)
        ->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false)->assertDontSee('data-consent-open', false);
    app('auth')->forgetGuards();
    $this->flushSession();

    // a co-owner (their own profile is Live)
    expect($project->fresh()->isOwnedBy($coOwner))->toBeTrue();
    $this->actingAs($coOwner, 'talent')->get($url)
        ->assertOk()->assertDontSee('famaAnalytics')->assertDontSee('id="fama-consent"', false)->assertDontSee('data-consent-open', false)
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('loads on a Live profile and a public project, with the banner and the footer link', function () {
    asProductionWithGa();
    $live = Talent::factory()->create(['is_published' => true]);
    $project = Project::factory()->for($live)->create(['visibility' => Project::PUBLIC]);

    foreach ([route('talent.public', ['slug' => $live->slug]), route('talent.work', ['slug' => $live->slug, 'project' => $project])] as $url) {
        $this->get($url)->assertOk()->assertSee('famaAnalytics')->assertSee('id="fama-consent"', false)->assertSee('data-consent-open', false);
    }
});
