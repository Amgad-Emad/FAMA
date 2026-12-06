<?php

namespace App\Services;

use App\Models\Post;
use App\Models\Project;
use App\Models\Talent;
use App\Support\Features;
use App\Support\PrivacyPolicy;
use App\Support\Seo;
use App\Support\SeoCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * The XML sitemaps (ADR-AO) — read-only, so no transactions.
 *
 *  /sitemap.xml                  the index: one entry per file below
 *  /sitemaps/pages.xml           the public entry points (feed, privacy policy, discovery when on)
 *  /sitemaps/profiles-{n}.xml    every LIVE profile (is_published — the same rule the profile
 *                                page uses; private, draft, suspended and deleted are left out)
 *  /sitemaps/projects-{n}.xml    every PUBLIC project of a Live profile (the project page's rule;
 *                                drafts and link-only projects are left out)
 *
 * Every page is listed in BOTH locales (English unprefixed, Arabic under /ar),
 * each <url> carrying the full en / ar / x-default hreflang set
 * (`Seo::localeUrls` — the same set the page's <head> prints). `per_page` counts
 * PAGES, so a file holds twice that many <url> entries (well under 50,000).
 *
 * lastmod: a profile = the newer of its published_at and its latest public
 * project's updated_at (NOT talents.updated_at — every profile view bumps it
 * through increment('view_count')); a project = its updated_at; the feed = the
 * newest published post; the privacy policy = its "Last updated" date.
 *
 * Cached through SeoCache (retired by SitemapObserver, 60-minute backstop).
 */
class SitemapService
{
    /**
     * The sitemap index (XML).
     */
    public function index(): string
    {
        return SeoCache::remember('sitemap:index', function (): string {
            $files = [['loc' => route('seo.sitemap.file', ['file' => 'pages']), 'lastmod' => null]];

            foreach (['profiles', 'projects'] as $kind) {
                $pages = $this->pageCount($kind);
                for ($n = 1; $n <= $pages; $n++) {
                    $files[] = ['loc' => route('seo.sitemap.file', ['file' => "{$kind}-{$n}"]), 'lastmod' => null];
                }
            }

            return view('seo.sitemap-index', ['files' => $files])->render();
        });
    }

    /**
     * One sitemap file by name (`pages`, `profiles-{n}`, `projects-{n}`), or
     * null when there is no such file.
     */
    public function file(string $file): ?string
    {
        if ($file === 'pages') {
            return SeoCache::remember('sitemap:'.$file, fn () => $this->urlset($this->pageUrls()));
        }
        if (! preg_match('/^(profiles|projects)-([1-9]\d{0,5})$/', $file, $m)) {
            return null;
        }
        [$kind, $page] = [$m[1], (int) $m[2]];
        if ($page > $this->pageCount($kind)) {
            return null;
        }

        return SeoCache::remember('sitemap:'.$file, fn () => $this->urlset(
            $kind === 'profiles' ? $this->profileUrls($page) : $this->projectUrls($page),
        ));
    }

    /**
     * The public entry points. Discovery pages only while their feature is on.
     * Login and register are NOT listed (robots.txt disallows them).
     *
     * @return list<array{loc: string, lastmod: ?string, priority: string}>
     */
    private function pageUrls(): array
    {
        $latestPost = Post::query()->published()->max('published_at');

        $urls = [
            ['loc' => route('feed'), 'lastmod' => $latestPost ? Carbon::parse($latestPost)->toAtomString() : null, 'priority' => '0.8'],
            ['loc' => route('privacy'), 'lastmod' => PrivacyPolicy::updatedAt()->toAtomString(), 'priority' => '0.3'],
        ];
        if (Features::enabled('discover')) {
            $urls[] = ['loc' => route('discover'), 'lastmod' => null, 'priority' => '0.7'];
        }
        if (Features::enabled('brands')) {
            $urls[] = ['loc' => route('brands.discover'), 'lastmod' => null, 'priority' => '0.5'];
        }

        return $urls;
    }

    /**
     * One page of Live profiles, lastmod = newer of published_at and the latest
     * public project's updated_at (one correlated subquery, no N+1).
     *
     * @return list<array{loc: string, lastmod: ?string, priority: string}>
     */
    private function profileUrls(int $page): array
    {
        return $this->profiles()
            ->orderBy('id')
            ->forPage($page, $this->perPage())
            ->select(['id', 'slug', 'published_at'])
            ->addSelect(['latest_project_at' => Project::query()
                ->listed()
                ->select(DB::raw('max(updated_at)'))
                ->whereColumn('projects.talent_id', 'talents.id')])
            ->get()
            ->map(fn (Talent $t) => [
                'loc' => route('talent.public', ['slug' => $t->slug]),
                'lastmod' => $this->newest($t->published_at, $t->getAttribute('latest_project_at')),
                'priority' => '0.9',
            ])
            ->all();
    }

    /**
     * One page of public projects that belong to a Live profile.
     *
     * @return list<array{loc: string, lastmod: ?string, priority: string}>
     */
    private function projectUrls(int $page): array
    {
        return $this->projects()
            ->orderBy('projects.id')
            ->forPage($page, $this->perPage())
            ->get(['projects.id', 'projects.updated_at', 'talents.slug as owner_slug'])
            ->map(fn (Project $p) => ['loc' => route('talent.work', ['slug' => $p->owner_slug, 'project' => $p->id]), 'lastmod' => $p->updated_at?->toAtomString(), 'priority' => '0.8'])
            ->all();
    }

    /**
     * Live profiles: published and not deleted (SoftDeletes scopes the rest out).
     */
    private function profiles(): Builder
    {
        return Talent::query()->where('is_published', true)->whereNotNull('slug');
    }

    /**
     * Listed (public) projects whose owner's profile is Live — never a draft
     * or a link-only project (ADR-AT).
     */
    private function projects(): Builder
    {
        return Project::query()
            ->listed()
            ->join('talents', 'talents.id', '=', 'projects.talent_id')
            ->where('talents.is_published', true)
            ->whereNull('talents.deleted_at');
    }

    /**
     * A <urlset> document: each page once per locale, every entry carrying
     * the page's full hreflang set.
     *
     * @param  list<array{loc: string, lastmod: ?string, priority: string}>  $pages
     */
    private function urlset(array $pages): string
    {
        $urls = [];
        foreach ($pages as $page) {
            $alternates = Seo::localeUrls($page['loc'], LaravelLocalization::getDefaultLocale());   // built outside the locale group
            foreach ($alternates as $locale => $loc) {
                if ($locale !== 'x-default') {
                    $urls[] = ['loc' => $loc, 'alternates' => $alternates] + $page;
                }
            }
        }

        return view('seo.sitemap', ['urls' => $urls])->render();
    }

    /**
     * The later of two timestamps as an Atom string (null when both are null).
     */
    private function newest(mixed $a, mixed $b): ?string
    {
        $dates = array_filter([$a, $b], fn ($d) => $d !== null && $d !== '');
        if ($dates === []) {
            return null;
        }

        return collect($dates)->map(fn ($d) => Carbon::parse($d))->max()->toAtomString();
    }

    /**
     * How many files of one kind ('profiles' | 'projects') exist — at least 1.
     * Cached with the files (SeoCache), so a request for a cached file never
     * runs the count again; retired with them by SitemapObserver.
     */
    private function pageCount(string $kind): int
    {
        $total = (int) SeoCache::remember('sitemap:count:'.$kind, fn (): string => (string) ($kind === 'profiles' ? $this->profiles() : $this->projects())->count());

        return max(1, (int) ceil($total / $this->perPage()));
    }

    private function perPage(): int
    {
        return max(1, (int) config('seo.sitemap.per_page', 5000));
    }
}
