<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The cache behind the crawler files (ADR-AO): every sitemap file and
 * llms.txt is stored under a shared VERSION token, so one `flush()` retires
 * them all at once without knowing which `profiles-{n}` / `projects-{n}` keys
 * exist. Stale entries simply age out at `seo.sitemap.cache_minutes` — that
 * expiry is also the backstop for writes that fire no model events (seeders
 * under WithoutModelEvents, query-builder updates).
 *
 * Flushed by App\Observers\SitemapObserver when a profile or project goes in
 * or out of public view. Plain strings only — never Eloquent models.
 */
final class SeoCache
{
    private const VERSION_KEY = 'seo:version';

    /**
     * Return the cached body for $key, building it with $build on a miss.
     */
    public static function remember(string $key, \Closure $build): string
    {
        return Cache::remember(
            'seo:'.self::version().':'.$key,
            now()->addMinutes((int) config('seo.sitemap.cache_minutes', 60)),
            $build,
        );
    }

    /**
     * Retire every cached crawler file: the next request rebuilds it.
     * A fresh random token (not an increment) because the database cache
     * store cannot increment a key that does not exist yet.
     */
    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, Str::random(12));
    }

    /**
     * The current version token ('0' until the first flush).
     */
    private static function version(): string
    {
        return (string) Cache::get(self::VERSION_KEY, '0');
    }
}
