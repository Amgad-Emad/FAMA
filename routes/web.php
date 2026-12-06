<?php

use App\Http\Controllers\Admin\Auth\AdminLoginController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\TalentEmailVerificationController;
use App\Http\Controllers\Brand\TalentMessageController;
use App\Http\Controllers\BrandDiscoveryController;
use App\Http\Controllers\BrandMessageController;
use App\Http\Controllers\BrandProfileController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\Feed\FeedController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDiscoveryController;
use App\Http\Controllers\PublicRecognitionController;
use App\Http\Controllers\PublicReviewController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\Talent\TalentLookupController;
use App\Http\Controllers\TalentProfileController;
use App\Support\Auth\Guards;
use App\Support\Features;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/*
|--------------------------------------------------------------------------
| Web routes (locale-prefixed)
|--------------------------------------------------------------------------
|
| Every web route lives inside the mcamara locale group so URLs are prefixed
| with the locale (/ar/...). The default locale (en) is hidden, so /login and
| /ar/login both resolve. Public pages are unguarded; each entity's dashboard
| sits behind its own guard (auth:admin | auth:brand | auth:talent).
|
*/

/*
| Crawler files (ADR-AO) — at the site root, OUTSIDE the locale group (their
| addresses never change), and registered before the /{slug} catch-all.
*/
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/sitemaps/{file}.xml', [SeoController::class, 'sitemapFile'])
    ->where('file', '[a-z]+(-[0-9]+)?')->name('seo.sitemap.file');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('seo.llms');

/*
| Google Sign-In for talents — OUTSIDE the locale group so the callback has ONE
| address that matches the redirect URI registered with Google exactly.
| `guest:talent,brand,admin` (never plain `guest`, which checks only the default
| admin guard).
*/
Route::middleware('guest:talent,brand,admin')->group(function () {
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

/*
| Talent email verification link (ADR-AS) — outside the locale group so the
| signed URL never meets a locale redirect. The signature (with expiry) + the
| email hash prove the inbox; it only verifies when signed in as THAT talent
| (signed out → login → back here; another talent → refused).
*/
Route::get('/talent/email/verify/{id}/{hash}', [TalentEmailVerificationController::class, 'verify'])
    ->whereNumber('id')->middleware(['no-referrer', 'signed', 'throttle:6,1'])->name('talent.verification.verify');

Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    // NOTE: no `localeSessionRedirect`. With hideDefaultLocaleInURL=true it traps
    // users on a non-default locale (session `ar` bounces the prefix-less EN URL
    // back to /ar). The URL prefix is the single source of truth for locale.
    'middleware' => ['localizationRedirect', 'localeViewPath'],
], function () {

    // --- Public (no login wall) ---------------------------------------------
    // Public talent (fama.com/{slug}) and brand (fama.com/brands/{slug})
    // profile pages are Phase 1 (they need their tables) and are added here,
    // unguarded, then.
    // The root opens the feed, or login when the feed has nothing to show.
    Route::get('/', [FeedController::class, 'home'])
        ->middleware('resolve.actor')->name('home');

    // --- Post-login entry point ---------------------------------------------
    // A single route('dashboard') that dispatches to the active guard's
    // dashboard (keeps Breeze's redirects working across all three entities).
    Route::get('/dashboard', function () {
        $guard = Guards::current();

        // A disabled guard's dashboard no longer exists (V1 feature flags) — send a
        // stray brand session to login rather than a 404 route.
        if ($guard === 'brand' && ! Features::brands()) {
            $guard = null;
        }

        return redirect()->route($guard !== null ? "{$guard}.dashboard" : 'login');
    })->name('dashboard');

    // --- Staff login (its own routes + view, separate from the public
    //     role-aware /login; the AdminLoginRequest pins the admin guard) -----
    Route::middleware('guest:admin')->prefix('admin')->group(function () {
        Route::get('/login', [AdminLoginController::class, 'create'])->name('admin.login');
        Route::post('/login', [AdminLoginController::class, 'store'])->name('admin.login.store');
    });

    // --- Guarded dashboards (one group per guard) ---------------------------
    Route::middleware('auth:admin')->prefix('admin')->name('admin.')
        ->group(base_path('routes/admin.php'));

    Route::middleware(['auth:brand', 'feature:brands'])->prefix('brand')->name('brand.')
        ->group(base_path('routes/brand.php'));

    // Old talent sessions end site-wide after a password change through
    // EnsureTalentSessionIsCurrent in the `web` group (ADR-AS) — not here.
    Route::middleware('auth:talent')->prefix('talent')->name('talent.')
        ->group(base_path('routes/talent.php'));

    // --- Admin profile (Breeze) ---------------------------------------------
    // Runs on the admin guard; brand/talent profile editors are dedicated
    // Phase 1 flows per docs/specs.
    Route::middleware('auth:admin')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    // Role-aware auth routes (login/register/password/verification/logout).
    require __DIR__.'/auth.php';

    // --- Public feed (Phase 5) — guests read everything (ADR-F8). MUST sit
    //     before the /{slug} talent catch-all so /feed and /posts resolve. ---
    require __DIR__.'/feed.php';

    // --- Privacy Policy (public, both locales: /privacy-policy and
    //     /ar/privacy-policy). Required by Google's OAuth consent screen and
    //     linked from the shared footer. Before the /{slug} catch-all. ---
    Route::view('/privacy-policy', 'legal.privacy')->name('privacy');

    // --- Location drop lists (City options per country; static, public) ---
    Route::get('/locations/{country}/cities', [LocationController::class, 'cities'])
        ->where('country', '[A-Za-z]{2}')->middleware('throttle:120,1')->name('locations.cities');

    // --- Public discovery + talent sub-pages (before the {slug} catch-all) ---
    // Hidden in V1 (feature `discover` — the routes stay registered and 404 when off).
    Route::middleware('feature:discover')->group(function () {
        Route::get('/discover', [DiscoveryController::class, 'index'])->name('discover');
        Route::get('/discover/search', [DiscoveryController::class, 'search'])->name('discover.search');
    });

    // Public brand discovery + opportunities (talent-facing) — gated behind the
    // `brands` feature flag for the V1 release. The static `/brands` + `/brands/feed`
    // paths MUST be registered before the `/brands/{brand:slug}` binding, else
    // "feed" is swallowed as a slug.
    Route::middleware('feature:brands')->group(function () {
        Route::get('/brands', [BrandDiscoveryController::class, 'index'])->name('brands.discover');
        Route::get('/brands/feed', [BrandDiscoveryController::class, 'feed'])->name('brands.discover.feed');

        // Public campaign browsing (talent-facing "opportunities" board).
        Route::get('/projects', [ProjectDiscoveryController::class, 'index'])->name('projects.browse');
        Route::get('/projects/feed', [ProjectDiscoveryController::class, 'feed'])->name('projects.browse.feed');
    });

    // Talent→brand messaging entry (mirror of brand.talents.message, ADR-P): the
    // public brand profile / campaign browser "Message" CTA points here.
    Route::middleware('feature:messaging')->group(function () {
        Route::get('/brands/{brand:slug}/message', BrandMessageController::class)->name('brand.message');
    });

    // Public brand profile + campaign detail (two-segment paths, so they never
    // collide with the single-segment /{slug} talent catch-all). Gated behind `brands`.
    Route::middleware('feature:brands')->group(function () {
        Route::get('/brands/{brand:slug}', [BrandProfileController::class, 'show'])->name('brand.public');
        Route::get('/brands/{brand:slug}/projects/{project:slug}', [BrandProfileController::class, 'project'])
            ->scopeBindings()->name('brand.project.public');
    });

    Route::get('/{slug}/review', [PublicReviewController::class, 'create'])
        ->where('slug', '[A-Za-z0-9\-]+')->name('talent.review.create');
    Route::post('/{slug}/review', [PublicReviewController::class, 'store'])
        ->where('slug', '[A-Za-z0-9\-]+')->name('talent.review.store');

    // Peer recognitions (ADR-Z) — talent → talent, so unlike a review these
    // require a signed-in talent (enforced in the controller, which redirects a
    // guest to the talent login with this form as the intended URL).
    Route::get('/{slug}/recognise', [PublicRecognitionController::class, 'create'])
        ->where('slug', '[A-Za-z0-9\-]+')->name('talent.recognition.create');
    Route::post('/{slug}/recognise', [PublicRecognitionController::class, 'store'])
        ->where('slug', '[A-Za-z0-9\-]+')->name('talent.recognition.store');

    Route::get('/{slug}/work/{project}', [ProjectController::class, 'show'])
        ->where('slug', '[A-Za-z0-9\-]+')->name('talent.work');

    // Lazy skill-tab fetch (talent-spec) — returns one skill's rendered blocks as an
    // envelope for the public profile's tab panels (ADR-R).
    Route::get('/{slug}/tab/{skill}', [TalentProfileController::class, 'tab'])
        ->where('slug', '[A-Za-z0-9\-]+')->where('skill', '[A-Za-z0-9\-]+')->name('talent.tab');

    // Contract initiation — booking CTA (no-login enquiry capture). Gated behind `contracts`.
    Route::middleware('feature:contracts')->group(function () {
        Route::get('/{slug}/enquire', [EnquiryController::class, 'create'])
            ->where('slug', '[A-Za-z0-9\-]+')->name('talent.enquire');
        Route::post('/{slug}/enquire', [EnquiryController::class, 'store'])
            ->where('slug', '[A-Za-z0-9\-]+')->name('talent.enquire.store');
    });

    // Brand↔talent messaging entry (public profile primary "Message" CTA, ADR-P).
    Route::middleware('feature:messaging')->group(function () {
        Route::get('/brand/talents/{talent:slug}/message', TalentMessageController::class)
            ->name('brand.talents.message');
    });

    // --- Nav "find a talent" search (ADR-AU): signed-in talents search PUBLIC profiles by
    //     name, @username, Fama/social link, skill, speciality or place. Two segments, so it
    //     never shadows a /{username}. ---
    Route::get('/search/talents', TalentLookupController::class)
        ->middleware(['auth:talent', 'throttle:talent-lookup'])->name('talents.lookup');

    // Public talent profile — fama.com/{slug}. MUST stay last: it is a
    // single-segment catch-all, so all named routes above take precedence. The
    // constraint keeps it to slug-shaped paths.
    Route::get('/{slug}', [TalentProfileController::class, 'show'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->name('talent.public');
});
