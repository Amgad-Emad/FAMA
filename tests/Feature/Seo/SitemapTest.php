<?php

use App\Models\Project;
use App\Models\Talent;
use App\States\TalentProfile\Unpublished;
use App\Support\PrivacyPolicy;
use App\Support\Seo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * The sitemap (ADR-AO, 2026-12-05 amendment): every public page in BOTH locales
 * (English unprefixed, Arabic under /ar) with the en / ar / x-default hreflang
 * set; only Live profiles and public projects of Live profiles; never login,
 * register, drafts or private pages; valid XML; and the cache retires the
 * moment something goes Live or Private — but NOT on a profile view.
 */
beforeEach(function () {
    Cache::flush();
    config(['seo.indexable' => true]);

    $this->live = Talent::factory()->create(['is_published' => true, 'slug' => 'lina-live', 'published_at' => '2026-11-01 10:00:00']);
    $this->private = Talent::factory()->create(['is_published' => false, 'status' => 'unpublished', 'slug' => 'pia-private']);
    $this->draft = Talent::factory()->draft()->create(['slug' => 'dan-draft']);

    $this->public = Project::factory()->for($this->live)->create(['visibility' => Project::PUBLIC]);
    $this->draftProject = Project::factory()->for($this->live)->draft()->create();
    $this->linkProject = Project::factory()->for($this->live)->linkOnly()->create();
    $this->privateOwners = Project::factory()->for($this->private)->create(['visibility' => Project::PUBLIC]);
});

/**
 * Parse a sitemap response as XML (fails the test on invalid XML) and return
 * its <url> entries as [loc => [hreflang => href]].
 *
 * @return array<string, array<string, string>>
 */
function sitemapEntries(string $xml): array
{
    $doc = simplexml_load_string($xml);
    expect($doc)->not->toBeFalse();

    $entries = [];
    foreach ($doc->url as $url) {
        $links = [];
        foreach ($url->children('http://www.w3.org/1999/xhtml')->link as $link) {
            $links[(string) $link->attributes()->hreflang] = (string) $link->attributes()->href;
        }
        $entries[(string) $url->loc] = $links;
    }

    return $entries;
}

it('lists every Live profile in both locales with the full hreflang set', function () {
    $root = rtrim(url('/'), '/');
    $entries = sitemapEntries($this->get('/sitemaps/profiles-1.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent());

    $alternates = ['en' => "$root/lina-live", 'ar' => "$root/ar/lina-live", 'x-default' => "$root/lina-live"];
    expect($entries)->toHaveKeys(["$root/lina-live", "$root/ar/lina-live"])
        ->and($entries["$root/lina-live"])->toBe($alternates)
        ->and($entries["$root/ar/lina-live"])->toBe($alternates);
});

it('never lists a Private or Draft profile', function () {
    $xml = $this->get('/sitemaps/profiles-1.xml')->getContent();

    expect($xml)->not->toContain('pia-private')->not->toContain('dan-draft');
});

it('lists public projects of Live profiles in both locales, and no draft, link-only or private-owner project', function () {
    $root = rtrim(url('/'), '/');
    $entries = sitemapEntries($this->get('/sitemaps/projects-1.xml')->assertOk()->getContent());

    expect(array_keys($entries))->toEqualCanonicalizing([
        "$root/lina-live/work/{$this->public->id}",
        "$root/ar/lina-live/work/{$this->public->id}",
    ]);
    expect($entries["$root/ar/lina-live/work/{$this->public->id}"])->toHaveKeys(['en', 'ar', 'x-default']);
});

it('lists the feed and the privacy policy in both locales, never login or register', function () {
    $root = rtrim(url('/'), '/');
    $xml = $this->get('/sitemaps/pages.xml')->assertOk()->getContent();
    $entries = sitemapEntries($xml);

    expect($entries)->toHaveKeys(["$root/feed", "$root/ar/feed", "$root/privacy-policy", "$root/ar/privacy-policy"])
        ->and($xml)->toContain('<lastmod>'.PrivacyPolicy::updatedAt()->toAtomString().'</lastmod>')
        ->not->toContain('/login')
        ->not->toContain('/register');
});

it('serves a valid sitemap index that points at every file', function () {
    $doc = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
    expect($doc)->not->toBeFalse();

    $files = [];
    foreach ($doc->sitemap as $sitemap) {
        $files[] = (string) $sitemap->loc;
    }

    expect($doc->getName())->toBe('sitemapindex')
        ->and($files)->toBe([
            route('seo.sitemap.file', ['file' => 'pages']),
            route('seo.sitemap.file', ['file' => 'profiles-1']),
            route('seo.sitemap.file', ['file' => 'projects-1']),
        ]);
});

it('dates a profile by the newer of going Live and its latest public project', function () {
    Project::query()->whereKey($this->public->id)->update(['updated_at' => '2026-11-20 09:30:00']);
    $xml = $this->get('/sitemaps/profiles-1.xml')->getContent();
    expect($xml)->toContain('<lastmod>'.Carbon::parse('2026-11-20 09:30:00')->toAtomString().'</lastmod>');

    Cache::flush();
    Project::query()->whereKey($this->public->id)->update(['updated_at' => '2026-10-01 00:00:00']);
    $xml = $this->get('/sitemaps/profiles-1.xml')->getContent();
    expect($xml)->toContain('<lastmod>'.Carbon::parse('2026-11-01 10:00:00')->toAtomString().'</lastmod>');
});

it('adds a profile the moment it goes Live and drops it the moment it goes Private', function () {
    expect($this->get('/sitemaps/profiles-1.xml')->getContent())->not->toContain('pia-private');   // now cached

    $this->private->update(['is_published' => true]);
    expect($this->get('/sitemaps/profiles-1.xml')->getContent())->toContain('pia-private');

    $this->live->update(['is_published' => false]);
    expect($this->get('/sitemaps/profiles-1.xml')->getContent())->not->toContain('lina-live');
});

it('adds a project the moment it is made public', function () {
    expect($this->get('/sitemaps/projects-1.xml')->getContent())->not->toContain("/work/{$this->draftProject->id}<");

    $this->draftProject->update(['visibility' => Project::PUBLIC]);
    expect($this->get('/sitemaps/projects-1.xml')->getContent())->toContain("/work/{$this->draftProject->id}<");
});

it('keeps the cache through a profile view (view_count bumps updated_at on every visit)', function () {
    $this->get('/sitemaps/profiles-1.xml');
    $version = Cache::get('seo:version');

    $this->live->increment('view_count');
    $this->live->update(['bio' => ['en' => 'A new bio.']]);

    expect(Cache::get('seo:version'))->toBe($version);
});

it('retires the cache only once the transaction commits', function () {
    $this->get('/sitemaps/profiles-1.xml');
    $version = Cache::get('seo:version');

    DB::transaction(function () use ($version) {
        $this->private->update(['is_published' => true]);
        expect(Cache::get('seo:version'))->toBe($version);   // not yet: another request would rebuild from old rows
    });

    expect(Cache::get('seo:version'))->not->toBe($version);
});

it('drops a profile made Private through the state machine (status saved, is_published projected quietly)', function () {
    expect($this->get('/sitemaps/profiles-1.xml')->getContent())->toContain('lina-live');   // cached

    DB::transaction(fn () => $this->live->status->transitionTo(Unpublished::class));

    expect($this->live->fresh()->is_published)->toBeFalse()
        ->and($this->get('/sitemaps/profiles-1.xml')->getContent())->not->toContain('lina-live');
});

it('serves a cached sitemap file without re-counting', function () {
    $this->get('/sitemaps/profiles-1.xml');

    DB::enableQueryLog();
    $this->get('/sitemaps/profiles-1.xml')->assertOk();
    $this->get('/sitemaps/profiles-1.xml');
    $counts = collect(DB::getQueryLog())->filter(fn ($q) => str_contains(strtolower($q['query']), 'count('));
    DB::disableQueryLog();

    expect($counts)->toBeEmpty();
});

it('builds locale URLs without mistaking a username for a locale prefix', function () {
    $root = rtrim(url('/'), '/');

    // English URLs carry no prefix, so a legacy username `en` (or `ar`) is a username.
    expect(Seo::localeUrls("$root/en", 'en'))->toBe(['en' => "$root/en", 'ar' => "$root/ar/en", 'x-default' => "$root/en"])
        ->and(Seo::localeUrls("$root/ar/work/3", 'en'))->toBe(['en' => "$root/ar/work/3", 'ar' => "$root/ar/ar/work/3", 'x-default' => "$root/ar/work/3"])
        // an Arabic URL loses exactly its own prefix
        ->and(Seo::localeUrls("$root/ar/lina-live", 'ar'))->toBe(['en' => "$root/lina-live", 'ar' => "$root/ar/lina-live", 'x-default' => "$root/lina-live"])
        ->and(Seo::localeUrls("$root/ar", 'ar')['en'])->toBe("$root/");
});

it('keeps a root URL with a query and no slash as the root', function () {
    URL::forceRootUrl('https://fama.so');

    expect(Seo::localeUrls('https://fama.so?x=1', 'en'))
        ->toBe(['en' => 'https://fama.so/', 'ar' => 'https://fama.so/ar', 'x-default' => 'https://fama.so/'])
        ->and(Seo::localeUrls('https://fama.so#top', 'en')['ar'])->toBe('https://fama.so/ar');
});
