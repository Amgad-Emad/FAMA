<?php

/*
|--------------------------------------------------------------------------
| SEO (ADR-AO)
|--------------------------------------------------------------------------
| Search + share + AI-crawler settings. App\Support\Seo reads this for every
| page's <head>; App\Services\SitemapService for /sitemap.xml; the
| SeoController for /robots.txt and /llms.txt.
*/

return [

    // Whether search engines may index the site at all. Off everywhere but
    // production unless set: a staging copy must never compete with the real
    // site in search. When off, robots.txt disallows everything and every
    // page says noindex.
    'indexable' => (bool) env('SEO_INDEXABLE', env('APP_ENV') === 'production'),

    'site_name' => env('SEO_SITE_NAME', 'Fama'),

    // The fallback description (pages with their own text replace it).
    'description' => 'Fama is where creative talent gets seen: photographers, models, stylists, directors, makeup artists and more show their projects, credit the people they made them with, and get found.',

    // The share picture used when a page has none of its own (public path).
    'default_image' => 'fama-ui/img/banners/feed.jpg',

    // Social accounts of Fama itself, for the Organization structured data.
    'same_as' => array_values(array_filter(explode(',', (string) env('SEO_SAME_AS', '')))),

    // Route names a search engine may index. EVERYTHING else is noindex —
    // an allowlist, so a new signed-in page can never leak into search.
    // login/register are deliberately OFF (robots.txt disallows them too).
    'indexable_routes' => [
        'home', 'feed', 'talent.public', 'talent.work', 'posts.show',
        'privacy',
        'discover', 'projects.browse', 'brands.discover', 'brand.public', 'brand.project.public',
    ],

    // Query flags that mark a private variant of a public page.
    'private_query' => ['preview', 'visitor'],

    // robots.txt (ADR-AO). Paths crawlers must stay out of — signed-in areas
    // and private JSON/redirect endpoints — each also disallowed under /ar.
    // A trailing `/` blocks a whole folder; a `$` anchors ONE page, so a
    // username that merely starts with the word (/profiler-sam) is never
    // blocked by accident. Auth pages (login, register, password, verify) are
    // deliberately NOT here: they are noindex (meta + X-Robots-Tag), and a
    // crawler must be ALLOWED to fetch a page to see its noindex — a blocked
    // URL can still be indexed from links, without its noindex.
    'robots_disallow' => [
        '/admin/', '/talent/', '/brand/', '/api/', '/docs$', '/docs/',
        '/dashboard$', '/profile$', '/notifications$', '/notifications/',
        '/auth/', '/search/', '/mentions/', '/links/',
    ],

    // Query flags crawlers must not fetch, in ANY parameter position
    // (`/*?*preview=` matches ?preview=1 and ?skill=x&preview=1).
    'robots_disallow_query' => ['preview', 'visitor'],

    // AI crawlers welcome on the public pages (same rules as everyone else).
    // Named explicitly so the site's stance is unambiguous and one line here
    // can shut any of them out later (move it to a Disallow: / group).
    'ai_crawlers' => [
        'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot',
        'anthropic-ai', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended',
        'CCBot', 'Meta-ExternalAgent', 'Amazonbot', 'Bytespider', 'cohere-ai', 'DuckAssistBot', 'MistralAI-User',
    ],

    'sitemap' => [
        // URLs per sitemap file (the protocol allows 50,000; smaller files stay fast).
        'per_page' => 5000,
        // How long a generated sitemap file (and llms.txt) is cached, in minutes —
        // the backstop: SitemapObserver clears the cache as soon as a profile or
        // project goes in or out of public view.
        'cache_minutes' => 60,
    ],
];
