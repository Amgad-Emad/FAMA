<?php

namespace App\Observers;

use App\Models\Project;
use App\Models\Talent;
use App\Support\SeoCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the sitemap + llms.txt current (ADR-AO): retires their cache the
 * moment a profile or project enters or leaves public view, or changes the
 * address it is listed under. Attached to Talent and Project via #[ObservedBy].
 *
 * Deliberately NARROW: a profile view runs `increment('view_count')`, which
 * fires `updated` on every visit — flushing on any update would rebuild the
 * sitemap on every page view. Only the columns below matter. Everything else
 * (a new bio, a retitled project) reaches the sitemap within the
 * `seo.sitemap.cache_minutes` expiry.
 *
 * Runs AFTER COMMIT (ShouldHandleEventsAfterCommit): flushing inside an open
 * transaction would let another request rebuild the cache from the old,
 * still-committed rows and keep them for an hour. The `is_published`
 * projection is written with saveQuietly() (no events), so this observer
 * never sees it — the SyncStateProjections listener's after-commit flush is
 * what covers it.
 */
class SitemapObserver implements ShouldHandleEventsAfterCommit
{
    /** The columns that decide whether / where each model is listed. */
    private const WATCHED = [
        Talent::class => ['is_published', 'status', 'slug'],
        Project::class => ['visibility', 'talent_id'],
    ];

    /**
     * A new public profile/project appears in the sitemap at once.
     */
    public function created(Model $model): void
    {
        $listed = $model instanceof Talent ? (bool) $model->is_published : $model->getAttribute('visibility') === Project::PUBLIC;
        if ($listed) {
            SeoCache::flush();
        }
    }

    /**
     * Going Live / Private / Draft, a new username, a visibility change or an
     * ownership hand-over changes what the sitemap lists.
     */
    public function updated(Model $model): void
    {
        if ($model->wasChanged(self::WATCHED[$model::class] ?? [])) {
            SeoCache::flush();
        }
    }

    /**
     * Deleted (soft or for good) — drop it from the sitemap.
     */
    public function deleted(Model $model): void
    {
        SeoCache::flush();
    }

    /**
     * A restored profile may be public again.
     */
    public function restored(Model $model): void
    {
        SeoCache::flush();
    }
}
