<?php

namespace App\Services;

use App\Models\Talent;
use App\Models\TalentType;
use App\Support\Features;
use App\Support\SeoCache;

/**
 * The AI map (ADR-AO): `/llms.txt` (the llmstxt.org format — Markdown an AI
 * assistant reads to understand the site) and `/robots.txt`. Read-only.
 *
 * llms.txt says what Fama is, how its pages are built (profile → skill tabs →
 * projects with credits), where the sitemap is, and lists the most recently
 * updated public profiles with their skills, so an assistant asked "find a
 * fashion stylist in Cairo" has real, current pages to point at. Cached like
 * the sitemaps (SeoCache — retired with them by SitemapObserver).
 */
class LlmsTxtService
{
    /** How many public profiles llms.txt lists (the sitemap has them all). */
    private const PROFILES = 100;

    /**
     * The llms.txt body (Markdown).
     */
    public function llms(): string
    {
        return SeoCache::remember('llms', function (): string {
            $profiles = Talent::query()
                ->where('is_published', true)->whereNotNull('slug')
                ->with(['talentTypes'])
                ->latest('updated_at')
                ->limit(self::PROFILES)
                ->get(['id', 'slug', 'display_name', 'base_city', 'base_country', 'updated_at']);

            return view('seo.llms', [
                'profiles' => $profiles,
                'skills' => TalentType::query()->alphabetical()->get(['id', 'name', 'slug']),
                'discover' => Features::enabled('discover'),
            ])->render();
        });
    }

    /**
     * The robots.txt body. A non-indexable site (staging, local) disallows
     * everything. Production keeps every crawler out of the signed-in areas,
     * private endpoints (`seo.robots_disallow`, each also under /ar) and the
     * ?preview / ?visitor variants in any parameter position — but NOT the
     * auth pages, which must stay fetchable so crawlers see their noindex.
     * It names the AI crawlers it welcomes (`seo.ai_crawlers`) with the same
     * rules — a crawler obeys only its most specific group, so the
     * rules are repeated there — and points at the sitemap.
     */
    public function robots(): string
    {
        if (! config('seo.indexable')) {
            return "User-agent: *\nDisallow: /\n";
        }

        $rules = [];
        foreach ((array) config('seo.robots_disallow', []) as $path) {
            $rules[] = 'Disallow: '.$path;
            $rules[] = 'Disallow: /ar'.$path;
        }
        foreach ((array) config('seo.robots_disallow_query', []) as $flag) {
            $rules[] = 'Disallow: /*?*'.$flag.'=';
        }
        $rules[] = 'Allow: /';

        $lines = ['User-agent: *', ...$rules, ''];

        $bots = (array) config('seo.ai_crawlers', []);
        if ($bots !== []) {
            $lines[] = '# AI assistants and AI search: welcome on every public page.';
            foreach ($bots as $bot) {
                $lines[] = 'User-agent: '.$bot;
            }
            array_push($lines, ...$rules);
            $lines[] = '';
        }

        $lines[] = 'Sitemap: '.route('seo.sitemap');

        return implode("\n", $lines)."\n";
    }
}
